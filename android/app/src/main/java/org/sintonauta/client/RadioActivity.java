// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

import android.content.*;
import android.graphics.Color;
import android.net.Uri;
import android.os.*;
import android.view.*;
import android.webkit.*;
import android.widget.*;
import androidx.activity.ComponentActivity;
import androidx.activity.OnBackPressedCallback;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.webkit.WebViewCompat;
import androidx.webkit.WebViewFeature;
import org.json.*;
import java.util.Collections;
import java.util.concurrent.CompletableFuture;
import android.util.Base64;
import java.io.*;
import java.net.URI;
import java.util.concurrent.atomic.AtomicBoolean;

public final class RadioActivity extends ComponentActivity implements RadioService.Observer, PodcastService.Observer {
    private static final boolean TEST = "prueba".equals(BuildConfig.FLAVOR);
    private String origin="https://"+BuildConfig.SITE_HOST;
    private String basePath="/";
    private boolean configured=!TEST;
    private String home(){return origin+basePath;}
    // Only the isolated test edition allows a user-selected trusted HTTPS site.
    private boolean configureTest(String value){
        try {
            URI u=URI.create(value.trim());
            String host=u.getHost(), path=u.getRawPath();
            if(!"https".equals(u.getScheme()) || host==null ||
               !host.matches("[a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?") ||
               !host.contains(".") || host.contains("..") || u.getPort()!=-1 ||
               u.getUserInfo()!=null || u.getRawQuery()!=null || u.getRawFragment()!=null) return false;
            if(path==null||path.isEmpty())path="/";
            if(!path.endsWith("/"))path+="/";
            if(!path.matches("/(?:[A-Za-z0-9_-]+/)*"))return false;
            origin="https://"+host; basePath=path; configured=true;
            CarDial.configure(this,home());
            return true;
        }catch(IllegalArgumentException ex){return false;}
    }
    private void chooseTestSite(){
        EditText field=new EditText(this);
        field.setSingleLine(true);field.setInputType(android.text.InputType.TYPE_CLASS_TEXT|android.text.InputType.TYPE_TEXT_VARIATION_URI);
        field.setHint("https://servidor.example/radio-app/");
        new android.app.AlertDialog.Builder(this).setTitle("Sintonauta · Pruebas")
            .setMessage("Introduce la URL HTTPS de tu instalación de confianza. No utilices servidores desconocidos. Esta edición tiene datos separados de la APK oficial.")
            .setView(field).setPositiveButton("Conectar",(d,w)->{
                if(!configureTest(field.getText().toString())){
                    showMessage("Dirección no válida. Usa HTTPS, sin puerto ni parámetros.",true);return;
                }
                getPreferences(MODE_PRIVATE).edit().putString("test_site",home()).apply();
                open();
            }).setNegativeButton("Cancelar",(d,w)->showMessage("Configura el servidor de pruebas para continuar.",true)).show();
    }
    private FrameLayout frame;
    private LinearLayout cover;
    private TextView message;
    private Button retry;
    private WebView web;
    private boolean failed, resumed, bridge, navigating;
    private String job;
    private final java.util.LinkedHashMap<String,Long> listeningTotals=new java.util.LinkedHashMap<>();
    private final java.util.HashSet<String> listeningEnded=new java.util.HashSet<>();
    private void emitListening(String id,long ms,boolean end){
        if(web==null||!isSitePage())return;
        web.evaluateJavascript("document.dispatchEvent(new CustomEvent('sn-native-meter',{detail:{job:"+JSONObject.quote(id)+",ms:"+ms+",final:"+end+"}}))",null);
    }
    @Override public void listening(String id,long ms,boolean end){
        if(id==null||!id.matches("(?:ep|live)-[a-z0-9-]{1,68}")||ms<0)return;
        long previous=listeningTotals.getOrDefault(id,0L);
        if(ms<previous)return;
        listeningTotals.put(id,ms);if(end)listeningEnded.add(id);
        while(listeningTotals.size()>64){String first=listeningTotals.keySet().iterator().next();listeningTotals.remove(first);listeningEnded.remove(first);}
        // WebView may suspend JavaScript while hidden. Retain the latest cumulative value.
        if(resumed||end)emitListening(id,ms,listeningEnded.contains(id));
    }
    private void replayListening(){
        for(java.util.Map.Entry<String,Long> e:listeningTotals.entrySet())emitListening(e.getKey(),e.getValue(),listeningEnded.contains(e.getKey()));
    }
    private int generation;
    private final Handler ui=new Handler(Looper.getMainLooper());
    private final Runnable timeout=()->{ if(navigating)error("La radio tarda en responder. Comprueba tu conexión."); };
    private boolean site(Uri u){
        return configured && u!=null && origin.equals(u.getScheme()+"://"+u.getEncodedAuthority());
    }
    private boolean internal(Uri u){
        if(!site(u))return false;
        String p=u.getEncodedPath();
        return basePath.equals(p)||(basePath+"index.php").equals(p)||(basePath+"descargas.html").equals(p)
                ||(basePath+"avisos.html").equals(p)||(basePath+"instalar.php").equals(p);
    }
    private String read(String name) throws IOException {
        try(InputStream in=getAssets().open(name);ByteArrayOutputStream data=new ByteArrayOutputStream()){
            byte[] buf=new byte[4096];int n;
            while((n=in.read(buf))!=-1)data.write(buf,0,n);
            return data.toString("UTF-8");
        }
    }
    private boolean isSitePage(){
        String s=web==null?null:web.getUrl();
        return s!=null && internal(Uri.parse(s));
    }
    private void stopMyRadio(){
        if(job!=null){RadioService.cancel(job);job=null;}
    }
    private String podcast;
    private boolean readingLocal;
    private String pausedWhileAway;
    private CompletableFuture<byte[]> pendingRead;
    private int readNumber, readSize;
    private void closeRead(){
        if(pendingRead!=null){pendingRead.cancel(false);pendingRead=null;}
    }
    private void stopPodcast(){
        pausedWhileAway=null;
        closeRead();
        if(podcast!=null){String previous=podcast;podcast=null;PodcastService.cancel(previous);}
    }
    @Override public void chunk(String id,long offset,int count,CompletableFuture<byte[]> result){
        if(!id.equals(podcast) || !isSitePage() || count<=0 || count>EpisodePlan.CHUNK || offset<0){
            result.cancel(false);return;
        }
        closeRead();pendingRead=result;readSize=count;
        web.evaluateJavascript("window.SintonautaBloque?.("+JSONObject.quote(id)+","+(++readNumber)+","+offset+","+count+")",null);
    }
    @Override public void episode(String id,String event,EpisodePlan p){
        if(!id.equals(podcast))return;
        if(!resumed && TEST){
            if(p.playing)pausedWhileAway=null;
            else if(p.paused && !p.reason.isEmpty())pausedWhileAway=p.reason;
            else if("error".equals(event))pausedWhileAway="E1";
        }
        if("stopped".equals(event)||"error".equals(event)){closeRead();podcast=null;}
        if(!isSitePage())return;
        String data="{id:"+JSONObject.quote(id)+",event:"+JSONObject.quote(event)+",seq:"+p.sequence+
            ",reason:"+JSONObject.quote(p.reason)+",ms:"+p.at+",duration:"+p.duration+",paused:"+p.paused+",ready:"+p.ready+",playing:"+p.playing+",ended:"+p.ended+"}";
        web.evaluateJavascript("window.SintonautaEpisodio?.("+data+")",null);
    }
    private void podcastCommand(JSONObject q,String id,String op) throws JSONException{
        if(!"episode".equals(op)){
            if(!id.equals(podcast))return;
            if("block".equals(op)){
                if(q.getInt("n")!=readNumber||pendingRead==null)return;
                CompletableFuture<byte[]> f=pendingRead;pendingRead=null;
                try{
                    byte[] data=Base64.decode(q.getString("data"),Base64.NO_WRAP);
                    if(data.length==readSize)f.complete(data);else f.cancel(false);
                }catch(IllegalArgumentException ex){f.cancel(false);}
            }else if("stop".equals(op))stopPodcast();
            else if("state".equals(op))PodcastService.refresh(id);
            else PodcastService.control(id,op,q.getLong("seq"),q.optDouble("value",0));
            return;
        }
        PodcastService.Track t=new PodcastService.Track();
        t.id=id;
        t.title=title(q.optString("title","Episodio"));
        t.show=title(q.optString("show","Sintonauta · Podcasts"));
        t.local=q.optBoolean("local",false);
        if(t.local){
            t.bytes=q.getLong("bytes");
            if(t.bytes<=0 || t.bytes>8589934592L)throw new IllegalArgumentException();
        }else{
            t.url=q.getString("url");
            URI u=URI.create(t.url);
            if(t.url.length()>12000 || !"https".equalsIgnoreCase(u.getScheme()) || u.getUserInfo()!=null ||
               u.getHost()==null || "localhost".equalsIgnoreCase(u.getHost()) || u.getHost().endsWith(".local"))
                throw new IllegalArgumentException();
        }
        t.state.at=Math.max(0,Math.min(2592000000L,q.optLong("ms")));
        t.state.speed=(float)Math.max(.5,Math.min(1.5,q.optDouble("rate",1)));
        t.state.volume=(float)Math.max(0,Math.min(1,q.optDouble("volume",.8)));
        t.sleep=q.optLong("timer");
        if(failed || (!resumed && !(podcast!=null && podcast.equals(q.optString("after")) && PodcastService.nextAllowed(podcast)))){
            episodeError(id);return;
        }
        stopMyRadio();closeRead();podcast=id;readingLocal=t.local;pausedWhileAway=null;
        PodcastService.start(this,t);
    }
    private String title(String s){
        s=s.replaceAll("[\\p{Cntrl}]"," ").trim();
        return s.length()>160?s.substring(0,160):s;
    }
    private void episodeError(String id){
        if(isSitePage())web.evaluateJavascript("window.SintonautaEpisodio?.({id:"+JSONObject.quote(id)+",event:'error'})",null);
    }
    private String pendingExport;
    private void exportData(String json){
        if(!resumed || pendingExport!=null || json==null || !json.startsWith("{"))return;
        pendingExport=json;
        try{
            startActivityForResult(new Intent(Intent.ACTION_CREATE_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE)
                .setType("application/json").putExtra(Intent.EXTRA_TITLE,"Sintonauta-datos.json"),719);
        }catch(ActivityNotFoundException e){pendingExport=null;Toast.makeText(this,"Copia los datos desde la pantalla.",Toast.LENGTH_LONG).show();}
    }
    @Override public void onActivityResult(int request,int result,Intent data){
        super.onActivityResult(request,result,data);
        if(request!=719)return;
        final String body=pendingExport;
        pendingExport=null;
        if(body==null || result!=RESULT_OK || data==null || data.getData()==null || !"content".equals(data.getData().getScheme()))return;
        final Uri target=data.getData();
        new Thread(()->{
            try(java.io.OutputStream out=getContentResolver().openOutputStream(target,"wt")){
                if(out==null)throw new IOException();
                out.write(body.getBytes(java.nio.charset.StandardCharsets.UTF_8));
            }catch(Exception e){runOnUiThread(()->Toast.makeText(this,"No se pudo guardar. Vuelve a intentarlo.",Toast.LENGTH_LONG).show());}
        }).start();
    }
    private void command(String input){
        if(isSitePage()){
            if("car-ready".equals(input)){CarDial.ready(this,true);RadioService.refreshCarDial();return;}
            if("car-logout".equals(input)){CarDial.ready(this,false);RadioService.invalidateCar();return;}
            if("car-invalidate".equals(input)){RadioService.invalidateCar();return;}
        }
        if(input!=null && input.startsWith("datos:") && isSitePage()){
            if(input.length()<=8000000)exportData(input.substring(6));
            else Toast.makeText(this,"Exportación grande. Usa un navegador.",Toast.LENGTH_LONG).show();
            return;
        }
        if(input==null || input.length()>132000 || !isSitePage())return;
        String id=null;
        try{
            JSONObject q=new JSONObject(input);
            id=q.getString("id");
            if(!id.matches("[a-z0-9-]{1,72}"))return;
            String cmd=q.getString("cmd");
            if(id.startsWith("ep-")){podcastCommand(q,id,cmd);return;}
            if(input.length()>17000)return;
            float volume=(float)Math.max(0,Math.min(1,q.optDouble("volume",0.8)));
            if(cmd.equals("stop")){
                if(id.equals(job))stopMyRadio();
                return;
            }
            if(cmd.equals("state")){RadioService.refresh(id);return;}
            if(cmd.equals("volume")){if(id.equals(job))RadioService.setVolume(id,volume);return;}
            if(!cmd.equals("play") || !resumed || failed){state(id,"manual");return;}
            JSONArray sources=q.getJSONArray("sources");
            if(sources.length()<1 || sources.length()>2)throw new IllegalArgumentException();
            String[] urls=new String[sources.length()];boolean[] hls=new boolean[urls.length];
            for(int i=0;i<urls.length;i++){
                JSONObject src=sources.getJSONObject(i);
                String url=src.getString("url");
                URI u=URI.create(url);
                if(url.length()>7000 || !"https".equalsIgnoreCase(u.getScheme()) || u.getUserInfo()!=null ||
                    u.getHost()==null || u.getHost().equalsIgnoreCase("localhost") || u.getHost().endsWith(".local"))
                    throw new IllegalArgumentException();
                urls[i]=url;hls[i]=src.optBoolean("hls",false);
            }
            String name=q.optString("name","Sintonauta").replaceAll("[\\p{Cntrl}]"," ").trim();
            if(name.length()>100)name=name.substring(0,100);
            stopPodcast();job=id;
            RadioService.request(this,new Intent(this,RadioService.class).putExtra("id",id)
                .putExtra("name",name).putExtra("urls",urls).putExtra("hls",hls).putExtra("volume",volume),id);
        }catch(JSONException|IllegalArgumentException ex){
            if(id!=null && id.matches("ep-[a-z0-9-]{1,68}")){episodeError(id);return;}
            if(id!=null && id.matches("[a-z0-9-]{1,72}"))state(id,"manual");
        }
    }
    @Override public void state(String id,String phase){
        if(id==null || web==null || !isSitePage())return;
        if(id.equals(job) && (phase.equals("stopped") || phase.equals("manual")))job=null;
        String data="{id:"+JSONObject.quote(id)+",phase:"+JSONObject.quote(phase)+"}";
        web.evaluateJavascript("window.SintonautaEstado?.("+data+")",null);
    }
    private void showMessage(String msg,boolean allowRetry){
        message.setText(msg);retry.setVisibility(allowRetry?View.VISIBLE:View.GONE);
        cover.setVisibility(View.VISIBLE);
    }
    private void error(String msg) {
        navigating=false;failed=true;ui.removeCallbacks(timeout);
        showMessage(msg,true);
    }
    private void begin(){
        generation++;failed=false;navigating=true;
        showMessage("Abriendo Sintonauta…",false);
        ui.removeCallbacks(timeout);ui.postDelayed(timeout,25000);
    }
    private void open(){
        if(!configured){chooseTestSite();return;}
        if(web==null)createBrowser();
        if(web==null || !bridge)return;
        begin();web.loadUrl(home());
    }
    private void external(Uri uri){
        if(uri==null || !"https".equalsIgnoreCase(uri.getScheme()) || uri.getHost()==null)return;
        try {startActivity(new Intent(Intent.ACTION_VIEW,uri).addCategory(Intent.CATEGORY_BROWSABLE));}
        catch(ActivityNotFoundException e){Toast.makeText(this,"No se ha podido abrir este enlace.",Toast.LENGTH_SHORT).show();}
    }
    private void createBrowser(){
        if(!WebViewFeature.isFeatureSupported(WebViewFeature.WEB_MESSAGE_LISTENER)
            || !WebViewFeature.isFeatureSupported(WebViewFeature.DOCUMENT_START_SCRIPT)){
            error("Actualiza Android System WebView o Chrome desde Google Play para usar Sintonauta.");
            return;
        }
        WebView browser=new WebView(this);
        web=browser;
        browser.setBackgroundColor(Color.rgb(244,243,237));
        WebSettings settings=browser.getSettings();
        settings.setAllowFileAccess(false);settings.setAllowContentAccess(false);
        settings.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        settings.setDomStorageEnabled(true);settings.setJavaScriptEnabled(true);
        settings.setJavaScriptCanOpenWindowsAutomatically(false);
        settings.setMediaPlaybackRequiresUserGesture(false);
        settings.setSupportMultipleWindows(false);
        CookieManager.getInstance().setAcceptThirdPartyCookies(browser,false);
        try {
            WebViewCompat.addWebMessageListener(browser,"SintonautaPort",Collections.singleton(origin),
                (view,msg,origin,main,reply)->{
                    if(view==web && main && site(origin) && msg.getType()==androidx.webkit.WebMessageCompat.TYPE_STRING)
                        command(msg.getData());
                });
            JSONArray paths=new JSONArray();
            for(String suffix:new String[]{"","index.php","descargas.html","avisos.html","instalar.php"})paths.put(basePath+suffix);
            String client="{version:"+JSONObject.quote(BuildConfig.VERSION_NAME)+",code:"+BuildConfig.VERSION_CODE+",test:"+TEST+"}";
            String script="(()=>{if(window!==window.top||location.origin!=="+JSONObject.quote(origin)+
                "||!"+paths.toString()+".includes(location.pathname))return;Object.defineProperty(window,'SnAndroidClient',{value:Object.freeze("+client+")});\n"+
                read("native.js")+"\n"+read("atras.js")+"\n"+read("podcast.js")+"\n})();";
            WebViewCompat.addDocumentStartJavaScript(browser,script,Collections.singleton(origin));
            bridge=true;
        }catch(IOException|RuntimeException ex){
            web=null;browser.destroy();error("No se pudo iniciar el reproductor. Actualiza Android System WebView.");return;
        }
        browser.setWebChromeClient(new WebChromeClient());
        browser.setDownloadListener((url,ua,content,mime,size)->{
            Uri u=Uri.parse(url);if(site(u))external(u);
        });
        browser.setWebViewClient(new WebViewClient(){
            @Override public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest req){
                if(!req.isForMainFrame())return false;
                Uri uri=req.getUrl();
                if(internal(uri))return false;
                if(req.hasGesture() && "mailto".equalsIgnoreCase(uri.getScheme())){
                    try{startActivity(new Intent(Intent.ACTION_SENDTO,uri));}catch(ActivityNotFoundException e){
                        Toast.makeText(RadioActivity.this,"Abre tu correo y copia la dirección.",Toast.LENGTH_SHORT).show();}
                }else if(req.hasGesture())external(uri);
                return true;
            }
            @Override public void onPageStarted(WebView view,String url,android.graphics.Bitmap icon){
                if(view!=web)return;
                stopPodcast();stopMyRadio();listeningTotals.clear();listeningEnded.clear();
                if(!internal(Uri.parse(url))){view.stopLoading();error("Destino no disponible.");return;}
                begin();
            }
            @Override public void onReceivedError(WebView view,WebResourceRequest req,WebResourceError e){
                if(view==web && req.isForMainFrame())error("No hay conexión con Sintonauta. Vuelve a intentarlo cuando tengas cobertura.");
            }
            @Override public void onReceivedHttpError(WebView view,WebResourceRequest req,WebResourceResponse r){
                if(view==web && req.isForMainFrame())error("Sintonauta no está disponible en este momento.");
            }
            @Override public void onPageFinished(WebView view,String url){
                if(view!=web || failed || !isSitePage() || !url.equals(view.getUrl()))return;
                int g=generation;
                view.evaluateJavascript("!!(document.body && document.body.childElementCount && !document.body.hidden)",ok->{
                    if(generation!=g || failed || web!=view)return;
                    if(!"true".equals(ok)){error("No se pudo mostrar la página de Sintonauta.");return;}
                    ui.removeCallbacks(timeout);navigating=false;
                    cover.setVisibility(View.GONE);
                    CookieManager.getInstance().flush();
                });
            }
            @Override public boolean onRenderProcessGone(WebView view,RenderProcessGoneDetail detail){
                if(view==web){
                    web=null;stopPodcast();stopMyRadio();frame.removeView(view);view.destroy();
                    error("Se ha interrumpido la vista. Pulsa Reintentar para volver a la radio.");
                }
                return true;
            }
        });
        frame.addView(browser,0,new FrameLayout.LayoutParams(-1,-1));
    }
    private void back(){
        if(web==null || failed || navigating || !isSitePage()){moveTaskToBack(true);return;}
        int g=generation;
        AtomicBoolean handled=new AtomicBoolean();
        Runnable fallback=()->{
            if(!handled.compareAndSet(false,true) || generation!=g || web==null || !resumed)return;
            Uri u=Uri.parse(web.getUrl());
            if(u.getQuery()!=null || !(basePath.equals(u.getEncodedPath()) || (basePath+"index.php").equals(u.getEncodedPath())))open();
            else moveTaskToBack(true);
        };
        ui.postDelayed(fallback,1300);
        web.evaluateJavascript("(()=>{try{return !!window.SintonautaBack?.()}catch(e){return false}})()",answer->{
            ui.removeCallbacks(fallback);
            if(!"true".equals(answer))fallback.run();else handled.set(true);
        });
    }
    @Override protected void onCreate(Bundle state){
        super.onCreate(state);
        frame=new FrameLayout(this);
        frame.setBackgroundColor(Color.rgb(25,46,42));
        ViewCompat.setOnApplyWindowInsetsListener(frame,(view,insets)->{
            androidx.core.graphics.Insets a=insets.getInsets(WindowInsetsCompat.Type.systemBars()|
                    WindowInsetsCompat.Type.displayCutout()|WindowInsetsCompat.Type.ime());
            view.setPadding(a.left,a.top,a.right,a.bottom);return WindowInsetsCompat.CONSUMED;
        });
        cover=new LinearLayout(this);cover.setGravity(Gravity.CENTER);cover.setOrientation(LinearLayout.VERTICAL);
        cover.setPadding(48,48,48,48);cover.setClickable(true);cover.setBackgroundColor(Color.rgb(244,243,237));
        ImageView logo=new ImageView(this);logo.setImageResource(R.drawable.planet);
        int px=Math.round(76*getResources().getDisplayMetrics().density);cover.addView(logo,px,px);
        message=new TextView(this);message.setGravity(Gravity.CENTER);message.setTextSize(17);
        message.setPadding(0,32,0,36);message.setTextColor(Color.rgb(25,46,42));cover.addView(message);
        retry=new Button(this);retry.setText("Reintentar");retry.setAllCaps(false);retry.setOnClickListener(v->open());
        cover.addView(retry);frame.addView(cover,new FrameLayout.LayoutParams(-1,-1));setContentView(frame);
        getOnBackPressedDispatcher().addCallback(this,new OnBackPressedCallback(true){
            @Override public void handleOnBackPressed(){ back(); }
        });
        RadioService.listen(this);PodcastService.listen(this);
        if(TEST)configureTest(getPreferences(MODE_PRIVATE).getString("test_site",""));
        else CarDial.configure(this,home());
        open();
    }
    @Override protected void onResume(){
        super.onResume();resumed=true;
        if(web!=null)web.onResume();
        if(job!=null)RadioService.refresh(job);
        if(podcast!=null)PodcastService.refresh(podcast);
        replayListening();
        if(isSitePage())web.evaluateJavascript("document.dispatchEvent(new Event('sn-android-enter'))",null);
        if(pausedWhileAway!=null){
            String label="E1".equals(pausedWhileAway)?"Error de reproducción":"Podcast en pausa";
            Toast.makeText(this,label+" · "+pausedWhileAway,Toast.LENGTH_LONG).show();
            pausedWhileAway=null;
        }
    }
    @Override protected void onPause(){
        resumed=false;
        // Streaming never needs a running view. Offline reads still use IndexedDB.
        if(web!=null && (podcast==null || !readingLocal))web.onPause();
        super.onPause();
    }
    @Override protected void onDestroy(){
        ui.removeCallbacksAndMessages(null);RadioService.detach(this);PodcastService.detach(this);stopPodcast();stopMyRadio();
        if(web!=null){WebView old=web;web=null;frame.removeView(old);old.destroy();}
        super.onDestroy();
    }
}
