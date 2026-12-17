// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

import android.app.*;
import android.content.*;
import android.graphics.BitmapFactory;
import android.content.pm.PackageManager;
import android.support.v4.media.MediaBrowserCompat;
import android.support.v4.media.MediaDescriptionCompat;
import android.support.v4.media.MediaMetadataCompat;
import android.support.v4.media.session.MediaSessionCompat;
import android.support.v4.media.session.PlaybackStateCompat;
import androidx.media.MediaBrowserServiceCompat;
import androidx.media.MediaSessionManager;
import android.media.session.MediaSession;

import android.net.*;
import android.os.*;
import androidx.media3.common.*;
import androidx.media3.exoplayer.ExoPlayer;
import java.lang.ref.WeakReference;
import java.util.*;
import java.util.concurrent.*;
import java.util.function.Consumer;

/** The live station, network observer and watchdog are independent of WebView timers. */
public final class RadioService extends MediaBrowserServiceCompat {
    static final String STOP=BuildConfig.APPLICATION_ID+".STOP", CHANNEL="radio_directo";
    static final int NOTICE=23;
    interface Observer { void state(String id,String phase); void listening(String id,long ms,boolean end); }
    private static WeakReference<Observer> observer=new WeakReference<>(null);
    private static RadioService active, browser;
    private static final boolean CAR="prueba".equals(BuildConfig.FLAVOR);
    private static final String REQUEST_KEY=UUID.randomUUID().toString();
    private static boolean carJob(String value){return value!=null&&value.startsWith("car-");}
    static void invalidateCar(){
        RadioService b=browser;
        if(b!=null){
            b.authGeneration++;b.clearCarSelection();
            b.notifyChildrenChanged(CarDial.RADIO);
        }
        if(carJob(wanted))cancel(wanted);
    }
    static void cancelForPodcast(){
        RadioService b=browser;
        if(b!=null)b.clearCarSelection();
        if(wanted!=null)cancel(wanted);
    }
    static void refreshCarDial(){if(browser!=null)browser.notifyChildrenChanged(CarDial.RADIO);}
    private static String wanted;
    static void listen(Observer o){ observer=new WeakReference<>(o); }
    static void detach(Observer o){ if(observer.get()==o)observer.clear(); }
    static void send(String id,String phase){
        Observer o=observer.get();
        if(o!=null && id!=null)o.state(id,phase);
    }
    // Requests and callbacks share the main thread. A queued start cannot revive a cancelled station.
    static void request(Context c,Intent intent,String id){
        if(!carJob(id)&&browser!=null)browser.clearCarSelection();
        PodcastService.cancelForRadio();
        wanted=id;
        intent.putExtra("internalRequest",REQUEST_KEY);
        try {
            if(Build.VERSION.SDK_INT>=26)c.startForegroundService(intent);
            else c.startService(intent);
        } catch(RuntimeException e) {
            wanted=null;
            if(active!=null)active.finishRadio("stopped");
            send(id,"manual");
            if(carJob(id)&&browser!=null)browser.carError("No se pudo iniciar la radio. Reintenta.");
        }
    }
    static void cancel(String id){
        if(!Objects.equals(id,wanted))return;
        wanted=null;
        if(active!=null)active.finishRadio("stopped");
    }
    static void setVolume(String id,float v){
        if(active!=null && id.equals(active.id) && id.equals(wanted)){
            active.volume=v;
            if(active.player!=null)active.player.setVolume(v);
        }
    }
    static void refresh(String id) {
        if(!id.equals(wanted))send(id,"stopped");
        else if(active!=null && id.equals(active.id)){active.meter(active.player!=null&&active.player.isPlaying(),false);send(id,active.phase);}
    }

    private final Handler ui=new Handler(Looper.getMainLooper());
    private final LivePlan plan=new LivePlan();
    private ListeningClock listening=new ListeningClock();
    private void meter(boolean running,boolean end){
        long total=listening.sample(SystemClock.elapsedRealtime(),running);
        Observer o=observer.get();if(o!=null&&id!=null)o.listening(id,total,end);
    }
    private ConnectivityManager manager;
    private Network lastNet;
    private boolean validated, observing, published, started;
    private String id,title,phase;
    private String[] urls;
    private boolean[] hls;
    private float volume;
    private MediaSessionCompat media;
    private final Handler browseUi=new Handler(Looper.getMainLooper());
    private final ExecutorService catalog=new ThreadPoolExecutor(1,1,0L,TimeUnit.MILLISECONDS,
        new ArrayBlockingQueue<>(4));
    private int authGeneration,carGeneration;
    private boolean destroyed;
    private String lastCar;
    private void clearCarSelection(){
        carGeneration++;lastCar=null;
        if(!plan.active()){idleState();media.setActive(false);}
    }
    private static final long CAR_ACTIONS=PlaybackStateCompat.ACTION_PLAY_FROM_MEDIA_ID|
        PlaybackStateCompat.ACTION_PLAY|PlaybackStateCompat.ACTION_PLAY_PAUSE|
        PlaybackStateCompat.ACTION_PAUSE|PlaybackStateCompat.ACTION_STOP;
    private boolean allowed(String pkg,int uid){
        if(!CAR||pkg==null)return false;
        if(uid==android.os.Process.myUid()||uid==1000)return true;
        if(!pkg.equals("com.google.android.projection.gearhead")&&!pkg.equals("com.google.android.gms"))return false;
        PackageManager pm=getPackageManager();
        try{
            int flags=pm.getApplicationInfo("com.google.android.gms",0).flags;
            int system=android.content.pm.ApplicationInfo.FLAG_SYSTEM|android.content.pm.ApplicationInfo.FLAG_UPDATED_SYSTEM_APP;
            android.content.pm.ApplicationInfo client=pm.getApplicationInfo(pkg,0);
            return client.uid==uid && ((client.flags&system)!=0 ||
                ((flags&system)!=0&&pm.checkSignatures(pkg,"com.google.android.gms")==PackageManager.SIGNATURE_MATCH));
        }catch(PackageManager.NameNotFoundException|RuntimeException e){return false;}
    }
    private boolean controllerAllowed(){
        try{
            MediaSessionManager.RemoteUserInfo remote=media.getCurrentControllerInfo();
            return allowed(remote.getPackageName(),remote.getUid());
        }catch(RuntimeException e){return false;}
    }
    @Override public BrowserRoot onGetRoot(String pkg,int uid,Bundle hints){
        return allowed(pkg,uid)?new BrowserRoot(CarDial.ROOT,null):null;
    }
    private MediaBrowserCompat.MediaItem folder(String id,String name){
        return new MediaBrowserCompat.MediaItem(new MediaDescriptionCompat.Builder()
            .setMediaId(id).setTitle(name).build(),MediaBrowserCompat.MediaItem.FLAG_BROWSABLE);
    }
    private MediaBrowserCompat.MediaItem stationItem(CarDial.Station station){
        return new MediaBrowserCompat.MediaItem(new MediaDescriptionCompat.Builder()
            .setMediaId(CarDial.STATION+station.id).setTitle(station.name).setSubtitle(station.category)
            .build(),MediaBrowserCompat.MediaItem.FLAG_PLAYABLE);
    }
    private void getDial(Consumer<List<CarDial.Station>> done,Consumer<String> error){
        final CarDial.Request request;
        final int generation=authGeneration;
        try{request=CarDial.request(this);}
        catch(CarDial.Failure e){error.accept(e.getMessage());return;}
        try{
            catalog.execute(()->{
                List<CarDial.Station> rows=null;String problem=null;
                try{rows=CarDial.fetch(request);}
                catch(CarDial.Failure e){problem=e.getMessage();}
                catch(Exception e){problem="No se pudo cargar el dial. Reintenta.";}
                final List<CarDial.Station> loaded=rows;final String message=problem;
                browseUi.post(()->{
                    if(destroyed||generation!=authGeneration||!CarDial.sameSession(this,request)){
                        error.accept("La sesión ha cambiado. Abre Sintonauta en el móvil.");return;
                    }
                    if(message!=null)error.accept(message);else done.accept(loaded);
                });
            });
        }catch(RejectedExecutionException e){error.accept("El dial no está disponible.");}
    }
    @Override public void onLoadChildren(String parent,Result<List<MediaBrowserCompat.MediaItem>> result){
        if(CarDial.ROOT.equals(parent)){result.sendResult(Collections.singletonList(folder(CarDial.RADIO,"Mis emisoras")));return;}
        final int offset;
        if(CarDial.RADIO.equals(parent))offset=0;
        else if(parent.startsWith(CarDial.RADIO+":")){
            int value;
            try{value=Integer.parseInt(parent.substring(CarDial.RADIO.length()+1));}
            catch(NumberFormatException e){value=-1;}
            if(value<1||value>=CarDial.MAX_STATIONS||value%CarDial.PAGE!=0){result.sendResult(Collections.emptyList());return;}
            offset=value;
        }else{result.sendResult(Collections.emptyList());return;}
        result.detach();
        getDial(rows->{
            List<MediaBrowserCompat.MediaItem> items=new ArrayList<>();
            for(int i=offset;i<Math.min(rows.size(),offset+CarDial.PAGE);i++)items.add(stationItem(rows.get(i)));
            if(offset==0){
                for(int i=CarDial.PAGE;i<rows.size();i+=CarDial.PAGE)
                    items.add(folder(CarDial.RADIO+":"+i,"Emisoras "+(i+1)+"–"+Math.min(i+CarDial.PAGE,rows.size())));
            }
            if(items.isEmpty())items.add(folder("car-empty","No hay emisoras disponibles"));
            result.sendResult(items);
        },message->{
            if(!destroyed)carError(message);
            result.sendResult(Collections.singletonList(folder("car-empty",message)));
        });
    }
    private void carError(String message){
        if(destroyed||plan.active())return;
        media.setPlaybackState(new PlaybackStateCompat.Builder().setActions(CAR_ACTIONS)
            .setState(PlaybackStateCompat.STATE_ERROR,0,0).setErrorMessage(message).build());
    }
    private void selectCar(String stationId){
        if(!CAR||stationId==null||!stationId.matches("[A-Za-z0-9._-]{1,120}"))return;
        final int selection=++carGeneration;
        getDial(rows->{
            if(destroyed||selection!=carGeneration)return;
            for(CarDial.Station station:rows){
                if(!station.id.equals(stationId))continue;
                lastCar=stationId;
                String job="car-"+UUID.randomUUID();
                request(this,new Intent(this,RadioService.class).putExtra("id",job)
                    .putExtra("name",station.name).putExtra("carStation",station.id)
                    .putExtra("urls",station.urls).putExtra("hls",station.hls).putExtra("volume",0.8f),job);
                return;
            }
            carError("La emisora ya no está disponible en tu dial.");
        },message->{if(!destroyed&&selection==carGeneration)carError(message);});
    }
    private void idleState(){
        if(lastCar==null)media.setMetadata(null);
        long actions=CAR?CAR_ACTIONS:PlaybackStateCompat.ACTION_STOP|PlaybackStateCompat.ACTION_PAUSE;
        media.setPlaybackState(new PlaybackStateCompat.Builder().setActions(actions)
            .setState(lastCar!=null?PlaybackStateCompat.STATE_PAUSED:PlaybackStateCompat.STATE_STOPPED,0,0).build());
    }
    private ExoPlayer player;
    private final Runnable clock=()->check();
    private final ConnectivityManager.NetworkCallback networks=new ConnectivityManager.NetworkCallback(){
        @Override public void onAvailable(Network n){ ui.post(clock); }
        @Override public void onLost(Network n){ ui.post(clock); }
        @Override public void onCapabilitiesChanged(Network n,NetworkCapabilities caps){ ui.post(clock); }
    };
    @Override public void onCreate(){
        super.onCreate();
        browser=this;
        manager=getSystemService(ConnectivityManager.class);
        if(Build.VERSION.SDK_INT>=26){
            NotificationChannel channel=new NotificationChannel(CHANNEL,"Radio en directo",NotificationManager.IMPORTANCE_LOW);
            channel.setShowBadge(false);
            getSystemService(NotificationManager.class).createNotificationChannel(channel);
        }
        media=new MediaSessionCompat(this,"Sintonauta");
        media.setFlags(MediaSessionCompat.FLAG_HANDLES_MEDIA_BUTTONS|MediaSessionCompat.FLAG_HANDLES_TRANSPORT_CONTROLS);
        media.setCallback(new MediaSessionCompat.Callback(){
            @Override public void onPause(){carGeneration++;if(carJob(wanted))wanted=null;finishRadio("stopped");}
            @Override public void onStop(){carGeneration++;lastCar=null;if(carJob(wanted))wanted=null;finishRadio("stopped");}
            @Override public void onPlay(){
                if(plan.active())check();
                else if(lastCar!=null&&controllerAllowed())selectCar(lastCar);
            }
            @Override public void onPlayFromMediaId(String mediaId,Bundle extras){
                if(controllerAllowed()&&mediaId!=null&&mediaId.startsWith(CarDial.STATION))
                    selectCar(mediaId.substring(CarDial.STATION.length()));
            }
            @Override public void onCustomAction(String action,Bundle extra){
                if(STOP.equals(action)){carGeneration++;lastCar=null;finishRadio("stopped");}
            }
        },ui);
        idleState();
        setSessionToken(media.getSessionToken());
    }
    @Override public int onStartCommand(Intent intent,int flags,int startId){
        if(intent!=null&&!REQUEST_KEY.equals(intent.getStringExtra("internalRequest"))){
            if(!plan.active()&&wanted==null)stopSelfResult(startId);
            return START_NOT_STICKY;
        }
        if(intent==null || STOP.equals(intent.getAction())){
            if(intent==null || Objects.equals(intent.getStringExtra("id"),id)){
                carGeneration++;lastCar=null;finishRadio("stopped");
            }
            if(!plan.active())stopSelfResult(startId);
            return START_NOT_STICKY;
        }
        String incoming=intent.getStringExtra("id");
        if(incoming==null || !incoming.equals(wanted)){
            if(!plan.active())stopSelfResult(startId);
            return START_NOT_STICKY;
        }
        if(id!=null){meter(false,true);if(!id.equals(incoming))send(id,"stopped");}
        releasePlayer(); ui.removeCallbacks(clock);
        listening=new ListeningClock();
        active=this;
        id=incoming; title=intent.getStringExtra("name");
        urls=intent.getStringArrayExtra("urls"); hls=intent.getBooleanArrayExtra("hls");
        volume=intent.getFloatExtra("volume",0.8f);
        phase=null;started=false;lastNet=null;validated=false;
        plan.start(urls.length);
        try {
            media.setMetadata(new MediaMetadataCompat.Builder()
                .putString(MediaMetadataCompat.METADATA_KEY_MEDIA_ID,carJob(id)?CarDial.STATION+intent.getStringExtra("carStation"):id)
                .putString(MediaMetadataCompat.METADATA_KEY_TITLE,title)
                .putString(MediaMetadataCompat.METADATA_KEY_ARTIST,"Sintonauta · Radio")
                .putBitmap(MediaMetadataCompat.METADATA_KEY_ALBUM_ART,BitmapFactory.decodeResource(getResources(),R.drawable.planet)).build());
            update("opening");
            media.setActive(true);
            if(!observing){
                try {manager.registerDefaultNetworkCallback(networks);observing=true;}
                catch(RuntimeException ignored){ /* Polling remains active. */ }
            }
            check();
        }catch(RuntimeException e){finishRadio("manual");}
        return START_NOT_STICKY;
    }
    private void update(String next){
        if(next.equals(phase))return;
        phase=next;
        boolean playing=next.equals("playing");
        String text=playing?"En directo":next.equals("offline")?"Sin conexión · buscando red":
                next.equals("opening")?"Conectando…":"Reconectando…";
        media.setPlaybackState(new PlaybackStateCompat.Builder()
            .setActions(CAR?CAR_ACTIONS:PlaybackStateCompat.ACTION_STOP | PlaybackStateCompat.ACTION_PAUSE)
            .addCustomAction(STOP,"Detener",R.drawable.ic_stop)
            .setState(playing?PlaybackStateCompat.STATE_PLAYING:PlaybackStateCompat.STATE_BUFFERING,
                    PlaybackStateCompat.PLAYBACK_POSITION_UNKNOWN,playing?1:0).build());
        int opt=PendingIntent.FLAG_IMMUTABLE|PendingIntent.FLAG_UPDATE_CURRENT;
        PendingIntent open=PendingIntent.getActivity(this,0,new Intent(this,RadioActivity.class)
            .addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP|Intent.FLAG_ACTIVITY_CLEAR_TOP),opt);
        PendingIntent stop=PendingIntent.getService(this,1,new Intent(this,RadioService.class)
            .setAction(STOP).putExtra("id",id).putExtra("internalRequest",REQUEST_KEY),opt);
        Notification.Builder b=Build.VERSION.SDK_INT>=26?new Notification.Builder(this,CHANNEL):new Notification.Builder(this);
        Notification notice=b.setSmallIcon(R.drawable.ic_radio).setContentTitle(title).setContentText(text)
            .setCategory(Notification.CATEGORY_TRANSPORT).setOnlyAlertOnce(true).setOngoing(true)
            .setShowWhen(false).setContentIntent(open).setDeleteIntent(stop)
            .addAction(R.drawable.ic_stop,"Detener",stop)
            .setStyle(new Notification.MediaStyle().setMediaSession((MediaSession.Token)media.getSessionToken().getToken()).setShowActionsInCompactView(0)).build();
        if(!published){startForeground(NOTICE,notice);published=true;}
        else getSystemService(NotificationManager.class).notify(NOTICE,notice);
        send(id,next);
    }
    private void check(){
        ui.removeCallbacks(clock);
        if(!plan.active())return;
        Network net=manager.getActiveNetwork();
        NetworkCapabilities caps=net==null?null:manager.getNetworkCapabilities(net);
        boolean online=caps!=null && caps.hasCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET);
        boolean valid=online && caps.hasCapability(NetworkCapabilities.NET_CAPABILITY_VALIDATED);
        boolean changed=!Objects.equals(net,lastNet) || (plan.waiting() && !validated && valid);
        lastNet=net;validated=valid;
        boolean running=player!=null && player.isPlaying();
        meter(running,false);
        boolean focus=player!=null && player.getPlaybackSuppressionReason()==Player.PLAYBACK_SUPPRESSION_REASON_TRANSIENT_AUDIO_FOCUS_LOSS;
        LivePlan.Step s=plan.tick(SystemClock.elapsedRealtime(),online,changed,running,
                player==null?0:player.getCurrentPosition(),focus);
        if(s==LivePlan.Step.WAIT_NETWORK || !online){releasePlayer();update("offline");}
        else if(s==LivePlan.Step.OPEN)open();
        else if(s==LivePlan.Step.RETRY){releasePlayer();update("backoff");}
        else if(running)update("playing");
        schedule();
    }
    private void schedule(){
        ui.removeCallbacks(clock);
        if(plan.active())ui.postDelayed(clock,"offline".equals(phase)?12000:plan.waiting()?1000:2500);
    }
    private void failed(ExoPlayer who){
        if(player!=who || !plan.active())return;
        if(plan.fail(SystemClock.elapsedRealtime())==LivePlan.Step.RETRY){
            releasePlayer();update("backoff");schedule();
        }
    }
    private void open(){
        releasePlayer();
        update(started?"reopening":"opening");started=true;
        try {
            final ExoPlayer ex=new ExoPlayer.Builder(this)
                .setAudioAttributes(new AudioAttributes.Builder().setUsage(C.USAGE_MEDIA)
                    .setContentType(C.AUDIO_CONTENT_TYPE_MUSIC).build(),true)
                .setHandleAudioBecomingNoisy(true).setWakeMode(C.WAKE_MODE_NETWORK).build();
            player=ex;
            ex.setVolume(volume);
            ex.addListener(new Player.Listener(){
                @Override public void onPlayerError(PlaybackException error){ui.post(()->failed(ex));}
                @Override public void onPlaybackStateChanged(int state){
                    if(state==Player.STATE_ENDED)ui.post(()->failed(ex));
                    else if(state==Player.STATE_BUFFERING && ex==player && "playing".equals(phase))update("reopening");
                }
                @Override public void onIsPlayingChanged(boolean value){ if(ex==player){meter(value,false);if(value)update("playing");} }
                @Override public void onPlayWhenReadyChanged(boolean value,int reason){
                    if(!value)ui.post(()->{ if(ex==player && !ex.getPlayWhenReady())finishRadio("stopped"); });
                }
            });
            MediaItem.Builder item=new MediaItem.Builder().setUri(urls[plan.index]);
            if(hls[plan.index])item.setMimeType(MimeTypes.APPLICATION_M3U8);
            ex.setMediaItem(item.build());
            ex.prepare();ex.play();
        }catch(RuntimeException error){failed(player);}
    }
    private void releasePlayer(){
        meter(false,false);
        ExoPlayer ex=player;player=null;
        if(ex!=null)ex.release();
    }
    private void clean(){
        plan.stop();ui.removeCallbacksAndMessages(null);
        if(observing){
            try{manager.unregisterNetworkCallback(networks);}catch(RuntimeException ignored){}
            observing=false;
        }
        releasePlayer();idleState();media.setActive(lastCar!=null&&!destroyed);
        if(published){stopForeground(STOP_FOREGROUND_REMOVE);published=false;}
        if(active==this)active=null;
        if(Objects.equals(wanted,id))wanted=null;
    }
    private void finishRadio(String end){
        String old=id;
        meter(false,true);clean();id=null;
        send(old,end);
        stopSelf();
    }
    @Override public void onTaskRemoved(Intent i){if(!carJob(id))finishRadio("stopped");}
    @Override public void onDestroy(){
        destroyed=true;authGeneration++;carGeneration++;catalog.shutdownNow();
        if(browser==this)browser=null;
        String old=id;meter(false,true);clean();media.release();send(old,"stopped");super.onDestroy();
    }
}
