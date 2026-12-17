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
    private final Context context;
    private final CarCatalog.Selection selected;
    private final Runnable invalid;
    private final Handler ui=new Handler(Looper.getMainLooper());
    private boolean tracking, busy, closed, closing, disabled;
    private long observed,acknowledged,lastAttempt,lastStamp,pointAck,lastWall,lastTotal,batchAt;
    private final LinkedHashMap<Long,Long> bins=new LinkedHashMap<>();
    private int finalRetries;
    private JSONObject point;
    private JSONArray batch;
    private long batchSeconds;
    CarSync(Context c,CarCatalog.Selection s,Runnable invalid){
        context=c.getApplicationContext();selected=s;this.invalid=invalid;
        tracking=s.tracking&&!s.epoch.isEmpty();lastWall=s.timestamp();
    }
    static long hour(long from,long to,long delta){
        if(from<0||to<from||to-from>120000||delta<0||delta>to-from+3000)return -1;
        return from/3600000==to/3600000?to/3600000:-1;
    }
    void sample(long total,long position,long duration,boolean ready,boolean finished,boolean force){
        if(closed||disabled)return;
        long next=Math.max(observed,total/1000),wall=selected.timestamp(),added=next-observed;
        if(tracking&&added>0)bins.merge(hour(lastWall,wall,Math.max(0,total-lastTotal)),added,Long::sum);
        observed=next;lastWall=wall;lastTotal=Math.max(lastTotal,total);
        if(!tracking)acknowledged=observed;
        CarCatalog.Item item=selected.item;
        if(item.episode()&&(ready||finished)&&(position>0||finished||item.position>0)){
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
        closing=true;sample(total,position,duration,ready,finished,false);closed=true;flush(true);
    }
    private static String enc(String s){try{return URLEncoder.encode(s,"UTF-8");}catch(java.io.UnsupportedEncodingException e){throw new AssertionError(e);}}
    private void flush(boolean force){
        if(busy||disabled)return;
        if(!CarDial.sameSession(context,selected.request)){disabled=true;if(!closed&&!closing)ui.post(invalid);return;}
        if(!force&&SystemClock.elapsedRealtime()-lastAttempt<30000)return;
        CarCatalog.Item item=selected.item;
        // A server event ID is retained for retries within its deduplication
        // window. After that window, prefer dropping uncertain seconds over
        // possibly counting a successfully received request twice.
        if(batch!=null&&SystemClock.elapsedRealtime()-batchAt>=6900000){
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
        if(closed&&batch==null&&stamp<=pointAck)return;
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
        }catch(RejectedExecutionException e){busy=false;if(closed&&finalRetries++<2)ui.postDelayed(()->flush(true),3000);}
    }
    private void complete(JSONObject answer,boolean revoked,long sent,long stamp){
        busy=false;
        if(revoked||!CarDial.sameSession(context,selected.request)){
            disabled=true;batch=null;point=null;if(!closed&&!closing)ui.post(invalid);return;
        }
        if(answer!=null&&answer.optBoolean("ok")){
            acknowledged+=sent;batch=null;batchSeconds=0;pointAck=Math.max(pointAck,stamp);
            // Never send seconds from before a change of consent or history epoch.
            if(!answer.optBoolean("tracking")||!selected.epoch.equals(answer.optString("epoch"))){
                tracking=false;acknowledged=observed;bins.clear();
            }
            if(closed&&(tracking&&!bins.isEmpty()||point!=null&&point.optLong("updated")>pointAck))flush(true);
        }else if(closed&&finalRetries++<2)ui.postDelayed(()->flush(true),3000);
    }
}
