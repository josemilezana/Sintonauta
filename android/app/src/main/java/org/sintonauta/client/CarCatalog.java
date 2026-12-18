// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

import android.content.Context;
import android.graphics.Bitmap;
import android.graphics.BitmapFactory;
import android.os.SystemClock;
import android.util.Log;
import org.json.*;
import java.io.*;
import java.net.*;
import java.nio.charset.StandardCharsets;
import java.util.*;
import java.util.concurrent.*;
import javax.net.ssl.HttpsURLConnection;

/** Authenticated car catalogue. All selections are resolved again on the authenticated server. */
final class CarCatalog {
    static final String SHOWS="car-shows", SHOW="car-show:", RESUME="car-resume", QUEUE="car-queue", NEWS="car-news", QUICK="car-quick", FAVORITES="car-favorites", HABITUAL="car-habitual", EPISODE="car-episode:";
    static final int PAGE=25;
    static final class Item {
        final String id,title,subtitle,name,show,list,url,type,logo;
        final int page; final long position,published;
        final boolean preview,queue;
        Bitmap image;
        Item(JSONObject j) throws JSONException {
            id=j.getString("id");title=label(j.getString("title"),240);subtitle=label(j.optString("subtitle"),180);
            name=label(j.optString("name"),160);show=j.optString("show");list=j.optString("list");
            url=j.optString("url");type=j.optString("type");logo=j.optString("logo");page=j.optInt("page",1);
            position=Math.max(0,Math.min(31536000,j.optLong("position",0)));published=j.optLong("publishedAt",0);
            preview=j.optBoolean("preview");queue=j.optBoolean("queue");
            if(!validId(id)||title.isEmpty()||(!show.isEmpty()&&(!validId(show)||!id.matches("[a-f0-9]{64}")))||
                (!list.isEmpty()&&!list.matches("[a-f0-9]{24}"))||page<1||page>5000)
                throw new JSONException("Invalid catalogue item");
        }
        String mediaId(){return show.isEmpty()?CarDial.STATION+id:EPISODE+show+":"+id+":"+page+":"+list;}
        boolean episode(){return !show.isEmpty();}
        boolean playable(){return safeHttps(url);}
    }
    static String label(String s,int max){s=s.replaceAll("[\\p{Cntrl}]"," ").trim();return s.length()>max?s.substring(0,max):s;}
    static boolean validId(String id){return id!=null&&id.matches("[A-Za-z0-9_-]{1,128}");}
    static boolean safeHttps(String value){
        try{
            URI u=URI.create(value);String h=u.getHost();
            return value.length()<=7000&&"https".equalsIgnoreCase(u.getScheme())&&h!=null&&u.getUserInfo()==null&&u.getRawFragment()==null&&
                h.matches("(?i)(?:[a-z0-9-]+\\.)+[a-z]{2,63}")&&!h.matches("(?i).*\\.(?:local|localhost|internal|home|lan|test|invalid)$");
        }catch(RuntimeException e){return false;}
    }
    static String queryFor(String mediaId,boolean next){
        if(mediaId==null)return null;
        if(mediaId.startsWith(CarDial.STATION)){
            String id=mediaId.substring(CarDial.STATION.length());
            return validId(id)&&!next?"op=select&station="+id:null;
        }
        if(!mediaId.startsWith(EPISODE))return null;
        String[] parts=mediaId.substring(EPISODE.length()).split(":",-1);
        if(parts.length!=4||!validId(parts[0])||!parts[1].matches("[a-f0-9]{64}")||!parts[2].matches("[1-9][0-9]{0,3}")||
            Integer.parseInt(parts[2])>5000||(!parts[3].isEmpty()&&!parts[3].matches("[a-f0-9]{24}"))||next&&parts[3].isEmpty())return null;
        return "op=select&show="+parts[0]+"&episode="+parts[1]+"&page="+parts[2]+"&list="+parts[3]+(next?"&next=1":"");
    }
    static String stepQuery(String mediaId,boolean forward){
        String q=queryFor(mediaId,false);
        if(q==null||(!mediaId.startsWith(CarDial.STATION)&&mediaId.endsWith(":")))return null;
        return q+"&step="+(forward?"next":"prev");
    }
    static String queryText(String q){
        if(q==null)return "";
        String text=label(q,180);
        return text;
    }
    static Page search(CarDial.Request request,String q) throws IOException,JSONException {
        String body="q="+URLEncoder.encode(queryText(q),"UTF-8");
        return new Page(json(request,"op=search",body));
    }
    static final class Page {
        final List<Item> items=new ArrayList<>();final int next,nextPage;final boolean direct;
        Page(JSONObject j) throws JSONException {
            JSONArray a=j.getJSONArray("items");
            if(a.length()>PAGE)throw new JSONException("Invalid page size");
            for(int i=0;i<a.length();i++){
                try{items.add(new Item(a.getJSONObject(i)));}catch(JSONException bad){/* A malformed row is not a broken catalogue. */}
            }
            
            if(a.length()>0&&items.isEmpty())throw new JSONException("No valid catalogue rows");
            next=j.optInt("next",-1);nextPage=j.optInt("nextPage",-1);direct=j.optBoolean("direct",false);
        }
    }
    static final class Selection {
        final Item item;final CarDial.Request request;
        final String csrf,epoch,ivoox;
        final boolean tracking;
        final long clock,at,cleared,policy;
        Selection(JSONObject j,CarDial.Request request) throws JSONException {
            this.request=request;item=new Item(j.getJSONObject("item"));
            if(!item.playable())throw new JSONException("No HTTPS audio");
            JSONObject c=j.getJSONObject("context");
            csrf=c.getString("csrf");epoch=c.getString("epoch");ivoox=c.getString("ivoox");
            if(!csrf.matches("[a-f0-9]{64}"))throw new JSONException("Invalid session");
            tracking=c.getBoolean("tracking");cleared=c.getLong("cleared");policy=c.getLong("policy");
            clock=c.getLong("clock");at=SystemClock.elapsedRealtime();
        }
        long timestamp(){return clock+Math.max(0,SystemClock.elapsedRealtime()-at);}
    }
    static String base(CarDial.Request request){return request.url.substring(0,request.url.lastIndexOf('/')+1);}
    static JSONObject json(CarDial.Request request,String query,String body) throws IOException,JSONException {
        HttpsURLConnection c=(HttpsURLConnection)new URL(base(request)+(BuildConfig.FLAVOR.equals("prueba")?"car-dev104.php":"car.php")+"?"+query).openConnection();
        try{
            c.setConnectTimeout(7000);c.setReadTimeout(26000);c.setUseCaches(false);c.setInstanceFollowRedirects(false);
            c.setRequestProperty("Accept","application/json");c.setRequestProperty("Cookie",request.cookie);
            if(body!=null){
                c.setRequestMethod("POST");c.setDoOutput(true);c.setRequestProperty("Content-Type","application/x-www-form-urlencoded; charset=UTF-8");
                byte[] bytes=body.getBytes(StandardCharsets.UTF_8);c.setFixedLengthStreamingMode(bytes.length);
                try(OutputStream out=c.getOutputStream()){out.write(bytes);}
            }
            int status=c.getResponseCode();
            // The operation name and status are sufficient; never log URLs,
            // query identifiers, cookies, response bodies or account data.
            if(BuildConfig.DEBUG)Log.i("SintonautaAuto","HTTP "+query.split("&",2)[0]+" "+status);
            if(status==401||status==403||status==409||status==302||status==303)
                throw new CarDial.Failure("La sesión o las preferencias han cambiado. Abre Sintonauta.",true);
            if(status==404)throw new CarDial.Failure("Contenido o módulo Auto no disponible. Revisa Sintonauta.",false);
            if(status!=200)throw new CarDial.Failure("No se pudo consultar Sintonauta. Reintenta.",false);
            String kind=c.getContentType();
            if(kind==null||!kind.toLowerCase(Locale.ROOT).startsWith("application/json"))throw new IOException("Unexpected response");
            return new JSONObject(new String(read(c,2000000,28000),StandardCharsets.UTF_8));
        }finally{c.disconnect();}
    }
    static byte[] read(HttpsURLConnection c,int max,int ms) throws IOException {
        try(InputStream in=c.getInputStream();ByteArrayOutputStream out=new ByteArrayOutputStream()){
            byte[] buf=new byte[8192];long start=SystemClock.elapsedRealtime();int n;
            while((n=in.read(buf))!=-1){if(out.size()+n>max||SystemClock.elapsedRealtime()-start>ms)throw new IOException("Response limit");out.write(buf,0,n);}
            return out.toByteArray();
        }
    }
    static Page page(CarDial.Request request,String query) throws IOException,JSONException {
        return new Page(json(request,query,null));
    }
    static Selection select(CarDial.Request request,String query) throws IOException,JSONException {
        return new Selection(json(request,query,null),request);
    }
    // Android Auto only: use bounded small bitmaps (not Automotive OS);
    // never attach account cookies to a third-party artwork host.
    private static final ExecutorService ART=new ThreadPoolExecutor(4,4,30,TimeUnit.SECONDS,new ArrayBlockingQueue<>(32));
    static void artwork(CarDial.Request request,List<Item> items){
        List<Future<Bitmap>> tasks=new ArrayList<>();
        long until=SystemClock.elapsedRealtime()+3500;
        for(Item item:items){
            if(item.logo.isEmpty()){tasks.add(null);continue;}
            try{tasks.add(ART.submit(()->bitmap(request,item.logo)));}catch(RejectedExecutionException e){tasks.add(null);}
        }
        for(int i=0;i<tasks.size();i++){
            Future<Bitmap> f=tasks.get(i);if(f==null)continue;
            try{items.get(i).image=f.get(Math.max(1,until-SystemClock.elapsedRealtime()),TimeUnit.MILLISECONDS);}
            catch(Exception e){f.cancel(true);}
        }
    }
    private static Bitmap bitmap(CarDial.Request request,String logo){
        final boolean local=logo.matches("caratula\\.php\\?id=(?:radio|pod)-[a-z0-9-]+");
        if(!local&&!safeHttps(logo))return null;
        HttpsURLConnection c=null;
        try{
            c=(HttpsURLConnection)new URL(local?base(request)+logo:logo).openConnection();
            c.setConnectTimeout(2000);c.setReadTimeout(2000);c.setInstanceFollowRedirects(false);c.setUseCaches(false);
            if(local)c.setRequestProperty("Cookie",request.cookie);
            if(c.getResponseCode()!=200)return null;
            String mime=c.getContentType();if(mime==null||!mime.toLowerCase(Locale.ROOT).matches("image/(png|jpeg|jpg|webp|gif)(;.*)?"))return null;
            byte[] body=read(c,1000000,2500);
            BitmapFactory.Options opts=new BitmapFactory.Options();opts.inJustDecodeBounds=true;
            BitmapFactory.decodeByteArray(body,0,body.length,opts);
            if(opts.outWidth<=0||opts.outHeight<=0||opts.outWidth>4096||opts.outHeight>4096)return null;
            int sample=1;while(Math.max(opts.outWidth,opts.outHeight)/sample>128)sample*=2;
            opts.inSampleSize=sample;opts.inJustDecodeBounds=false;
            Bitmap b=BitmapFactory.decodeByteArray(body,0,body.length,opts);if(b==null)return null;
            float scale=Math.min(1f,64f/Math.max(b.getWidth(),b.getHeight()));
            return Bitmap.createScaledBitmap(b,Math.max(1,Math.round(b.getWidth()*scale)),Math.max(1,Math.round(b.getHeight()*scale)),true);
        }catch(Exception e){return null;}finally{if(c!=null)c.disconnect();}
    }
}
