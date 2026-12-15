// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

import android.app.*;
import android.content.*;
import android.graphics.BitmapFactory;
import android.media.MediaMetadata;
import android.media.session.MediaSession;
import android.media.session.PlaybackState;
import android.net.*;
import android.os.*;
import androidx.media3.common.*;
import androidx.media3.exoplayer.ExoPlayer;
import java.lang.ref.WeakReference;
import java.util.Objects;

/** The live station, network observer and watchdog are independent of WebView timers. */
public final class RadioService extends Service {
    static final String STOP=BuildConfig.APPLICATION_ID+".STOP", CHANNEL="radio_directo";
    static final int NOTICE=23;
    interface Observer { void state(String id,String phase); void listening(String id,long ms,boolean end); }
    private static WeakReference<Observer> observer=new WeakReference<>(null);
    private static RadioService active;
    private static String wanted;
    static void listen(Observer o){ observer=new WeakReference<>(o); }
    static void detach(Observer o){ if(observer.get()==o)observer.clear(); }
    static void send(String id,String phase){
        Observer o=observer.get();
        if(o!=null && id!=null)o.state(id,phase);
    }
    // Requests and callbacks share the main thread. A queued start cannot revive a cancelled station.
    static void request(Context c,Intent intent,String id){
        wanted=id;
        try {
            if(Build.VERSION.SDK_INT>=26)c.startForegroundService(intent);
            else c.startService(intent);
        } catch(RuntimeException e) {
            wanted=null;
            if(active!=null)active.finishRadio("stopped");
            send(id,"manual");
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
    private MediaSession media;
    private ExoPlayer player;
    private final Runnable clock=()->check();
    private final ConnectivityManager.NetworkCallback networks=new ConnectivityManager.NetworkCallback(){
        @Override public void onAvailable(Network n){ ui.post(clock); }
        @Override public void onLost(Network n){ ui.post(clock); }
        @Override public void onCapabilitiesChanged(Network n,NetworkCapabilities caps){ ui.post(clock); }
    };
    @Override public IBinder onBind(Intent i){ return null; }
    @Override public void onCreate(){
        super.onCreate();
        manager=getSystemService(ConnectivityManager.class);
        if(Build.VERSION.SDK_INT>=26){
            NotificationChannel channel=new NotificationChannel(CHANNEL,"Radio en directo",NotificationManager.IMPORTANCE_LOW);
            channel.setShowBadge(false);
            getSystemService(NotificationManager.class).createNotificationChannel(channel);
        }
        media=new MediaSession(this,"Sintonauta");
        media.setCallback(new MediaSession.Callback(){
            @Override public void onPause(){finishRadio("stopped");}
            @Override public void onStop(){finishRadio("stopped");}
            @Override public void onPlay(){ if(plan.active())check(); }
            @Override public void onCustomAction(String action,Bundle extra){
                if(STOP.equals(action))finishRadio("stopped");
            }
        },ui);
    }
    @Override public int onStartCommand(Intent intent,int flags,int startId){
        if(intent==null || STOP.equals(intent.getAction())){
            if(intent==null || Objects.equals(intent.getStringExtra("id"),id))finishRadio("stopped");
            if(!plan.active())stopSelfResult(startId);
            return START_NOT_STICKY;
        }
        String incoming=intent.getStringExtra("id");
        if(incoming==null || !incoming.equals(wanted)){
            if(!plan.active())stopSelfResult(startId);
            return START_NOT_STICKY;
        }
        if(id!=null)meter(false,true);
        releasePlayer(); ui.removeCallbacks(clock);
        listening=new ListeningClock();
        active=this;
        id=incoming; title=intent.getStringExtra("name");
        urls=intent.getStringArrayExtra("urls"); hls=intent.getBooleanArrayExtra("hls");
        volume=intent.getFloatExtra("volume",0.8f);
        phase=null;started=false;lastNet=null;validated=false;
        plan.start(urls.length);
        try {
            media.setMetadata(new MediaMetadata.Builder()
                .putString(MediaMetadata.METADATA_KEY_TITLE,title)
                .putString(MediaMetadata.METADATA_KEY_ARTIST,"Sintonauta · Radio")
                .putBitmap(MediaMetadata.METADATA_KEY_ALBUM_ART,BitmapFactory.decodeResource(getResources(),R.drawable.planet)).build());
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
        media.setPlaybackState(new PlaybackState.Builder()
            .setActions(PlaybackState.ACTION_STOP | PlaybackState.ACTION_PAUSE)
            .addCustomAction(STOP,"Detener",R.drawable.ic_stop)
            .setState(playing?PlaybackState.STATE_PLAYING:PlaybackState.STATE_BUFFERING,
                    PlaybackState.PLAYBACK_POSITION_UNKNOWN,playing?1:0).build());
        int opt=PendingIntent.FLAG_IMMUTABLE|PendingIntent.FLAG_UPDATE_CURRENT;
        PendingIntent open=PendingIntent.getActivity(this,0,new Intent(this,RadioActivity.class)
            .addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP|Intent.FLAG_ACTIVITY_CLEAR_TOP),opt);
        PendingIntent stop=PendingIntent.getService(this,1,new Intent(this,RadioService.class)
            .setAction(STOP).putExtra("id",id),opt);
        Notification.Builder b=Build.VERSION.SDK_INT>=26?new Notification.Builder(this,CHANNEL):new Notification.Builder(this);
        Notification notice=b.setSmallIcon(R.drawable.ic_radio).setContentTitle(title).setContentText(text)
            .setCategory(Notification.CATEGORY_TRANSPORT).setOnlyAlertOnce(true).setOngoing(true)
            .setShowWhen(false).setContentIntent(open).setDeleteIntent(stop)
            .addAction(R.drawable.ic_stop,"Detener",stop)
            .setStyle(new Notification.MediaStyle().setMediaSession(media.getSessionToken()).setShowActionsInCompactView(0)).build();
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
        releasePlayer();media.setActive(false);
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
    @Override public void onTaskRemoved(Intent i){finishRadio("stopped");}
    @Override public void onDestroy(){
        String old=id;meter(false,true);clean();media.release();send(old,"stopped");super.onDestroy();
    }
}
