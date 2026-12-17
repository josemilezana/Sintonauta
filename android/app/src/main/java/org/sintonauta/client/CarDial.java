// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

import android.content.Context;
import android.webkit.CookieManager;
import org.json.*;
import java.io.*;
import java.net.*;
import java.nio.charset.StandardCharsets;
import java.util.*;

/** Read-only, authenticated dial. No disk cache, no cookies to media hosts, no redirects. */
final class CarDial {
    static final String PREFS="car_dev", ROOT="car-root", RADIO="car-radio", STATION="car-station:";
    static final int PAGE=50, MAX_STATIONS=1000, MAX_BODY=4000000;
    static final class Station {
        final String id,name,category;
        final String[] urls;
        final boolean[] hls;
        Station(String id,String name,String category,List<String> u,List<Boolean> h){
            this.id=id;this.name=name;this.category=category;
            urls=u.toArray(new String[0]);hls=new boolean[h.size()];
            for(int i=0;i<h.size();i++)hls[i]=h.get(i);
        }
    }
    static final class Request {
        final String url,cookie;
        Request(String url,String cookie){this.url=url;this.cookie=cookie;}
    }
    static final class Failure extends IOException {
        final boolean auth;
        Failure(String message,boolean auth){super(message);this.auth=auth;}
    }
    static void configure(Context c,String site){
        android.content.SharedPreferences prefs=c.getSharedPreferences(PREFS,Context.MODE_PRIVATE);
        if(!site.equals(prefs.getString("site","")))prefs.edit().putString("site",site).putBoolean("ready",false).apply();
    }
    static void ready(Context c,boolean ready){
        c.getSharedPreferences(PREFS,Context.MODE_PRIVATE).edit().putBoolean("ready",ready).apply();
    }
    static String endpoint(String site) throws Failure {
        try {
            URI u=URI.create(site);
            if(!"https".equals(u.getScheme())||u.getHost()==null||u.getPort()!=-1||
                u.getUserInfo()!=null||u.getRawQuery()!=null||u.getRawFragment()!=null||
                u.getRawPath()==null||!u.getRawPath().matches("/(?:[A-Za-z0-9_-]+/)*"))
                throw new IllegalArgumentException();
            return site+"index.php?directory=state";
        }catch(RuntimeException e){throw new Failure("Configura Sintonauta en el móvil.",true);}
    }
    static Request request(Context c) throws Failure {
        android.content.SharedPreferences prefs=c.getSharedPreferences(PREFS,Context.MODE_PRIVATE);
        if(!prefs.getBoolean("ready",false))throw new Failure("Inicia sesión en Sintonauta desde el móvil.",true);
        String site=prefs.getString("site","");
        try {
            String endpoint=endpoint(site);
            String cookie=CookieManager.getInstance().getCookie(endpoint);
            if(cookie==null||cookie.trim().isEmpty())throw new Failure("Inicia sesión en Sintonauta desde el móvil.",true);
            return new Request(endpoint,cookie);
        } catch(Failure error){throw error;}
        catch(RuntimeException error){throw new Failure("Configura Sintonauta e inicia sesión en el móvil.",true);}
    }
    static boolean sameSession(Context c,Request old){
        try {
            Request current=request(c);
            return old.url.equals(current.url)&&old.cookie.equals(current.cookie);
        } catch(Failure e){return false;}
    }
    static List<Station> fetch(Request request) throws IOException,JSONException {
        javax.net.ssl.HttpsURLConnection connection=(javax.net.ssl.HttpsURLConnection)new URL(request.url).openConnection();
        try {
            connection.setRequestMethod("GET");
            connection.setConnectTimeout(6000);connection.setReadTimeout(6000);
            connection.setInstanceFollowRedirects(false);connection.setUseCaches(false);
            connection.setRequestProperty("Accept","application/json");
            connection.setRequestProperty("Cookie",request.cookie);
            int status=connection.getResponseCode();
            if(status==401||status==403||status==302||status==303)
                throw new Failure("Inicia sesión en Sintonauta desde el móvil.",true);
            if(status!=200)throw new Failure("No se pudo cargar el dial. Reintenta.",false);
            String kind=connection.getContentType();
            if(kind==null||!kind.toLowerCase(Locale.ROOT).startsWith("application/json"))
                throw new Failure("Respuesta inesperada del servidor.",false);
            try(InputStream in=connection.getInputStream();ByteArrayOutputStream body=new ByteArrayOutputStream()){
                byte[] buffer=new byte[8192];int n;long start=android.os.SystemClock.elapsedRealtime();
                while((n=in.read(buffer))!=-1){
                    if(body.size()+n>MAX_BODY||android.os.SystemClock.elapsedRealtime()-start>12000)
                        throw new Failure("El dial tarda demasiado en responder.",false);
                    body.write(buffer,0,n);
                }
                return parse(new String(body.toByteArray(),StandardCharsets.UTF_8));
            }
        }finally{connection.disconnect();}
    }
    private static String label(String s,int max){
        s=s.replaceAll("[\\p{Cntrl}]"," ").trim();
        return s.length()>max?s.substring(0,max):s;
    }
    private static void source(JSONObject s,List<String> u,List<Boolean> h){
        if(s==null||s.has("policy")&&!s.isNull("policy"))return;
        String raw=s.optString("url","");
        try{
            URI url=URI.create(raw);String host=url.getHost();
            if(raw.length()>7000||!"https".equalsIgnoreCase(url.getScheme())||host==null||
                url.getUserInfo()!=null||url.getRawFragment()!=null||
                host.equalsIgnoreCase("localhost")||host.toLowerCase(Locale.ROOT).endsWith(".local")||
                u.contains(raw))return;
            u.add(raw);h.add("hls".equals(s.optString("type")));
        }catch(IllegalArgumentException ignored){}
    }
    static List<Station> parse(String json) throws JSONException,IOException {
        JSONArray rows=new JSONObject(json).getJSONArray("stations");
        if(rows.length()>MAX_STATIONS)throw new Failure("El dial supera el límite de esta prueba.",false);
        List<Station> result=new ArrayList<>();Set<String> seen=new HashSet<>();
        for(int i=0;i<rows.length();i++){
            JSONObject row=rows.optJSONObject(i);
            if(row==null||row.has("policy")&&!row.isNull("policy"))continue;
            String id=row.optString("id",""),name=label(row.optString("name",""),100);
            if(!id.matches("[A-Za-z0-9._-]{1,120}")||name.isEmpty()||seen.contains(id))continue;
            List<String> urls=new ArrayList<>();List<Boolean> hls=new ArrayList<>();
            source(row,urls,hls);source(row.optJSONObject("alternate"),urls,hls);
            if(urls.isEmpty())continue;
            seen.add(id);result.add(new Station(id,name,label(row.optString("category",""),80),urls,hls));
        }
        return result;
    }
}
