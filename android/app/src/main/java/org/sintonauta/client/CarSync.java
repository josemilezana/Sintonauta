// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

import android.content.Context;
import android.os.*;
import org.json.*;
import java.util.*;
import java.net.URLEncoder;
import java.util.concurrent.*;

/** Only car jobs use this path. WebView jobs keep their existing native meter. */
final class CarSync {
    private static final ExecutorService IO=new ThreadPoolExecutor(1,1,0L,TimeUnit.MILLISECONDS,new ArrayBlockingQueue<>(16));
    // All members, including this registry, are used on the main thread.
    private static final LinkedHashSet<CarSync> LIVE=new LinkedHashSet<>();
    private static final ArrayDeque<CarSync> CLOSED=new ArrayDeque<>();
    private final Context context;
    private final CarCatalog.Selection selected;
    private final Runnable invalid;
    private final Handler ui=new Handler(Looper.getMainLooper());
    private boolean tracking, busy, closed, closing, disabled, urgent, pointAllowed=true;
    private long observed,acknowledged,lastAttempt,lastStamp,pointAck,lastWall,lastTotal,batchAt;
    private final LinkedHashMap<Long,Long> bins=new LinkedHashMap<>();
    private int failures;
    private long retryAt,closedAt;
    private final Runnable retry=()->flush(true);
    static void invalidateAll(){
        for(CarSync sync:new ArrayList<>(LIVE))sync.discard(false);
    }
    private void discard(boolean notify){
        disabled=true;ui.removeCallbacks(retry);bins.clear();batch=null;batchSeconds=0;point=null;
        CLOSED.remove(this);LIVE.remove(this);
        if(notify&&!closed&&!closing)ui.post(invalid);
    }
    private void retainClosed(){
        CLOSED.remove(this);CLOSED.addLast(this);
        while(CLOSED.size()>CarRetryPolicy.MAX_CLOSED){
            CarSync old=CLOSED.removeFirst();
            old.discard(false);
        }
    }
    private void retryLater(){
        long now=SystemClock.elapsedRealtime();
        if(closed&&CarRetryPolicy.expired(now,closedAt)){discard(false);return;}
        long delay=CarRetryPolicy.delay(++failures);
        retryAt=now+delay;
        ui.removeCallbacks(retry);ui.postDelayed(retry,delay);
    }
    private JSONObject point;
    private JSONArray batch;
    private long batchSeconds;
    CarSync(Context c,CarCatalog.Selection s,Runnable invalid){
        context=c.getApplicationContext();selected=s;this.invalid=invalid;
        tracking=s.tracking&&!s.epoch.isEmpty();lastWall=s.timestamp();LIVE.add(this);
    }
    static long hour(long from,long to,long delta){
        if(from<0||to<from||to-from>120000||delta<0||delta>to-from+3000)return -1;
        return from/3600000==to/3600000?to/3600000:-1;
    }
    void sample(long total,long position,long duration,boolean ready,boolean finished,boolean force){
        if(closed||disabled)return;
        long next=Math.max(observed,total/1000),wall=selected.timestamp(),added=next-observed;
        if(tracking&&added>0){
            bins.merge(hour(lastWall,wall,Math.max(0,total-lastTotal)),Math.min(1800,added),Long::sum);
            // Bound memory and the amount of delayed history; never replay an
            // unlimited accumulation after a long offline period.
            long pending=0;for(long n:bins.values())pending+=n;
            Iterator<Map.Entry<Long,Long>> old=bins.entrySet().iterator();
            while(pending>1800&&old.hasNext()){
                Map.Entry<Long,Long> row=old.next();long drop=Math.min(row.getValue(),pending-1800);
                if(drop==row.getValue())old.remove();else row.setValue(row.getValue()-drop);
                pending-=drop;
            }
        }
        observed=next;lastWall=wall;lastTotal=Math.max(lastTotal,total);
        if(!tracking)acknowledged=observed;
        CarCatalog.Item item=selected.item;
        if(pointAllowed&&item.episode()&&(ready||finished)&&(position>0||finished||item.position>0)){
            long pos=finished?0:Math.min(31536000,Math.max(0,position/1000)),len=duration>0?duration/1000:0;
            if(point==null||point.optLong("position")!=pos||point.optLong("duration")!=len||point.optBoolean("finished")!=finished){
                try{
                    lastStamp=Math.max(lastStamp+1,selected.timestamp());
                    point=new JSONObject().put("show",item.show).put("episode",item.id)
                        .put("list",item.list.isEmpty()?JSONObject.NULL:item.list).put("title",item.title).put("showName",item.name)
                        .put("page",item.page).put("publishedAt",item.published>0?item.published:JSONObject.NULL)
                        .put("position",pos).put("duration",len>0?len:JSONObject.NULL)
                        .put("finished",finished).put("preview",item.preview).put("updated",lastStamp);
                }catch(JSONException ignored){}
            }
        }
        if(force||SystemClock.elapsedRealtime()-lastAttempt>=30000)flush(force);
    }
    void close(long total,long position,long duration,boolean ready,boolean finished){
        if(closed||disabled)return;
        closing=true;sample(total,position,duration,ready,finished,false);
        if(disabled)return;
        closed=true;closedAt=SystemClock.elapsedRealtime();retainClosed();flush(true);
    }
    private static String enc(String s){try{return URLEncoder.encode(s,"UTF-8");}catch(java.io.UnsupportedEncodingException e){throw new AssertionError(e);}}
    private void flush(boolean force){
        if(disabled)return;
        if(force)urgent=true;
        if(busy)return;
        long now=SystemClock.elapsedRealtime();
        if(closed&&CarRetryPolicy.expired(now,closedAt)){discard(false);return;}
        if(!CarDial.sameSession(context,selected.request)){discard(true);return;}
        if(retryAt>now)return;
        if(!force&&now-lastAttempt<30000)return;
        ui.removeCallbacks(retry);urgent=false;
        CarCatalog.Item item=selected.item;
        // A server event ID is retained for retries within its deduplication
        // window. After that window, prefer dropping uncertain seconds over
        // possibly counting a successfully received request twice.
        if(batch!=null&&CarRetryPolicy.expired(now,batchAt)){
            acknowledged+=batchSeconds;batch=null;batchSeconds=0;
        }
        if(tracking&&batch==null&&!bins.isEmpty()){
            batch=new JSONArray();batchSeconds=0;batchAt=SystemClock.elapsedRealtime();
            try{
                Iterator<Map.Entry<Long,Long>> iterator=bins.entrySet().iterator();
                while(iterator.hasNext()&&batch.length()<8){
                    Map.Entry<Long,Long> entry=iterator.next();
                    long remain=entry.getValue();
                    while(remain>0&&batch.length()<8){
                        long n=Math.min(60,remain);
                        JSONObject event=new JSONObject().put("event",UUID.randomUUID().toString().replace("-",""))
                            .put("kind",item.episode()?"podcast":"radio").put("seconds",n)
                            .put("id",item.id).put("show",item.show).put("title",item.title)
                            .put("name",item.episode()?item.name:item.title).put("page",item.page)
                            .put("publishedAt",item.published>0?item.published:JSONObject.NULL);
                        if(entry.getKey()>=0)event.put("hour",entry.getKey());
                        batch.put(event);remain-=n;batchSeconds+=n;
                    }
                    if(remain==0)iterator.remove();else entry.setValue(remain);
                }
            }catch(JSONException e){batch=null;batchSeconds=0;}
        }
        long stamp=point!=null?point.optLong("updated"):0;
        if(closed&&batch==null&&stamp<=pointAck){discard(false);return;}
        String body="csrf="+enc(selected.csrf)+"&epoch="+enc(selected.epoch)+"&cleared="+selected.cleared+
            "&policy="+selected.policy+"&ivoox="+enc(selected.ivoox);
        if(batch!=null)body+="&batch="+enc(batch.toString());
        if(stamp>pointAck)body+="&point="+enc(point.toString());
        final String payload=body;final long sent=batchSeconds,sentStamp=stamp;
        busy=true;lastAttempt=SystemClock.elapsedRealtime();
        try{
            IO.execute(()->{
                JSONObject response=null;boolean revoked=false;
                try{
                    if(!CarDial.sameSession(context,selected.request))revoked=true;
                    else response=CarCatalog.json(selected.request,"op=sync",payload);
                }catch(CarDial.Failure e){revoked=e.auth;}
                catch(Exception ignored){}
                final JSONObject answer=response;final boolean deny=revoked;
                ui.post(()->complete(answer,deny,sent,sentStamp));
            });
        }catch(RejectedExecutionException e){busy=false;retryLater();}
    }
    private void complete(JSONObject answer,boolean revoked,long sent,long stamp){
        busy=false;if(disabled)return;
        if(revoked||!CarDial.sameSession(context,selected.request)){
            discard(true);return;
        }
        if(answer!=null&&answer.optBoolean("ok")){
            failures=0;retryAt=0;ui.removeCallbacks(retry);
            acknowledged+=sent;batch=null;batchSeconds=0;pointAck=Math.max(pointAck,stamp);
            if(!answer.optBoolean("pointAccepted",true)){pointAllowed=false;point=null;}
            // Never send seconds from before a change of consent or history epoch.
            if(!answer.optBoolean("tracking")||!selected.epoch.equals(answer.optString("epoch"))){
                tracking=false;acknowledged=observed;bins.clear();
            }
            boolean pending=(tracking&&!bins.isEmpty())||(point!=null&&point.optLong("updated")>pointAck);
            if(closed){if(pending)flush(true);else discard(false);}
            else if(urgent&&pending)flush(true);
        }else retryLater();
    }
}
