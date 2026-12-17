// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

import android.app.*;
import android.content.*;
import android.graphics.BitmapFactory;
import android.media.MediaMetadata;
import android.media.session.MediaSession;
import android.media.session.PlaybackState;
import android.os.*;
import androidx.media3.common.*;
import androidx.media3.exoplayer.ExoPlayer;
import androidx.media3.exoplayer.source.ProgressiveMediaSource;
import androidx.media3.exoplayer.source.DefaultMediaSourceFactory;
import androidx.media3.extractor.DefaultExtractorsFactory;
import java.lang.ref.WeakReference;
import java.util.concurrent.CompletableFuture;


/** Spoken audio has its own lifecycle. Never apply the live radio watchdog to a paused episode. */
public final class PodcastService extends Service {
    private static final String CHANNEL="podcasts",STOP="stop",PLAY="resume",PAUSE="pause";
    private static final int NOTICE=24;
    private static final String ACTION=BuildConfig.APPLICATION_ID+".podcast.";
    interface Observer {
        void episode(String id,String event,EpisodePlan state);
        void listening(String id,long ms,boolean end);
        void chunk(String id,long offset,int count,CompletableFuture<byte[]> result);
    }
    static final class Track {
        String id,title,show,url;
        long bytes, sleep;
        boolean local;
        CarCatalog.Selection car;
        CarSync sync;
        final EpisodePlan state=new EpisodePlan();
        final ListeningClock listening=new ListeningClock();
    }
    private static WeakReference<Observer> observer=new WeakReference<>(null);
    private static PodcastService current;
    private static Track pending;
    static void listen(Observer o){observer=new WeakReference<>(o);}
    static void detach(Observer o){if(observer.get()==o)observer.clear();}
    static long now(){return SystemClock.elapsedRealtime();}
    static void notifyPage(Track t,String event){
        Observer o=observer.get();
        if(t!=null && o!=null)o.episode(t.id,event,t.state);
    }
    static boolean owns(String id){
        return current!=null && current.track!=null && current.track.id.equals(id);
    }
    static boolean nextAllowed(String id){
        return owns(id) && current.track.state.canAdvance(now());
    }
    static boolean carActive(){return pending!=null&&pending.car!=null||current!=null&&current.track!=null&&current.track.car!=null;}
    static boolean carMatches(String id){return id!=null&&owns(id)&&current.track.car!=null;}
    static void cancelCar(){
        if(pending!=null&&pending.car!=null)pending=null;
        if(current!=null&&current.track!=null&&current.track.car!=null)current.finish("stopped");
    }
    static void carPause(){
        if(pending!=null&&pending.car!=null){pending.state.reason="P2";pending.state.pause(now());}
        if(current!=null&&current.track!=null&&current.track.car!=null)current.pauseFor("P2");
    }
    static void carResume(){
        if(pending!=null&&pending.car!=null)pending.state.resume();
        if(current!=null&&current.track!=null&&current.track.car!=null)current.resumeEpisode();
    }
    static void carSeek(long ms,boolean relative){
        if(current!=null&&current.track!=null&&current.track.car!=null)
            current.jump(relative?current.track.state.at+ms:ms);
    }
    static void start(Context c,Track t){
        if(t.car!=null)RadioService.stopRadioForCarPodcast();else RadioService.cancelForPodcast();
        pending=null;
        if(current!=null && current.track!=null){current.open(t);return;}
        pending=t;
        Intent launch=new Intent(c,PodcastService.class).putExtra("request",t.id);
        try{
            if(Build.VERSION.SDK_INT>=26)c.startForegroundService(launch);else c.startService(launch);
        } catch(RuntimeException e){pending=null;notifyPage(t,"error");}
    }
    static void cancelForRadio(){
        pending=null;
        if(current!=null && current.track!=null)current.finish("stopped");
    }
    static void cancel(String id){
        if(pending!=null && pending.id.equals(id))pending=null;
        if(owns(id))current.finish("stopped");
    }
    static void refresh(String id){
        if(owns(id))current.report("sync");
    }
    static void control(String id,String action,long seq,double value){
        Track t=owns(id)?current.track:pending;
        if(t==null || !t.id.equals(id) || !Double.isFinite(value) || !t.state.accept(seq))return;
        EpisodePlan p=t.state;
        if("pause".equals(action)){p.reason="P1";p.pause(now());}
        else if("resume".equals(action))p.resume();
        else if("seek".equals(action))p.at=p.bound((long)value);
        else if("rate".equals(action))p.speed=(float)Math.max(.5,Math.min(1.5,value));
        else if("volume".equals(action))p.volume=(float)Math.max(0,Math.min(1,value));
        else if("timer".equals(action)){t.sleep=(long)value;p.sleep(now(),t.sleep);}
        else return;
        if(owns(id))current.apply(action);
    }
    private final Handler ui=new Handler(Looper.getMainLooper());
    private Track track;
    private MediaSession media;
    private EpisodeAudio audio;
    // Keep the browser/session alive while car audio is in the foreground,
    // even if the head unit disconnects. No exported binder is used here.
    private boolean browserBound;
    private final ServiceConnection carConnection=new ServiceConnection(){
        @Override public void onServiceConnected(ComponentName name,IBinder binder){if(track!=null&&track.car!=null)report("sync");}
        @Override public void onServiceDisconnected(ComponentName name){if(track!=null&&track.car!=null){lastLabel=null;report("sync");}}
    };
    private void holdBrowser(){
        if(browserBound)return;
        try{browserBound=bindService(new Intent(this,RadioService.class).setAction("android.media.browse.MediaBrowserService"),carConnection,Context.BIND_AUTO_CREATE);}
        catch(RuntimeException ignored){}
    }
    private void releaseBrowser(){
        if(browserBound){browserBound=false;try{unbindService(carConnection);}catch(RuntimeException ignored){}}
    }
    private final BroadcastReceiver unplugged=new BroadcastReceiver(){
        @Override public void onReceive(Context context,Intent intent){
            if(android.media.AudioManager.ACTION_AUDIO_BECOMING_NOISY.equals(intent.getAction())
                    && track!=null && !track.state.paused && !track.state.ended)pauseFor("P4");
        }
    };
    private ExoPlayer player;
    private void meter(boolean running,boolean end){
        if(track==null)return;
        long total=track.listening.sample(now(),running);
        Observer o=observer.get();if(o!=null)o.listening(track.id,total,end);
    }
    private boolean published,ready,buffering;
    private long stableSince, metadataLength;
    private String lastLabel;
    private final Runnable timer=this::tick, reconnect=this::prepare;
    @Override public IBinder onBind(Intent intent){return null;}
    @Override public void onCreate(){
        super.onCreate();
        if(Build.VERSION.SDK_INT>=26){
            NotificationChannel channel=new NotificationChannel(CHANNEL,"Podcasts",NotificationManager.IMPORTANCE_LOW);
            channel.setShowBadge(false);
            getSystemService(NotificationManager.class).createNotificationChannel(channel);
        }
        audio=new EpisodeAudio(this,ui,this::focusChanged);
        IntentFilter filter=new IntentFilter(android.media.AudioManager.ACTION_AUDIO_BECOMING_NOISY);
        if(Build.VERSION.SDK_INT>=33)registerReceiver(unplugged,filter,Context.RECEIVER_NOT_EXPORTED);
        else registerReceiver(unplugged,filter);
        media=new MediaSession(this,"Sintonauta · Podcasts");
        media.setCallback(new MediaSession.Callback(){
            @Override public void onPause(){pauseFor("P2");}
            @Override public void onPlay(){resumeEpisode();}
            @Override public void onStop(){finish("stopped");}
            @Override public void onSeekTo(long ms){jump(ms);}
            @Override public void onFastForward(){if(track!=null)jump(track.state.at+15000);}
            @Override public void onRewind(){if(track!=null)jump(track.state.at-15000);}
            @Override public void onCustomAction(String action,Bundle extra){if(STOP.equals(action))finish("stopped");}
        },ui);
    }
    @Override public int onStartCommand(Intent intent,int flags,int startId){
        if(intent!=null && intent.getAction()!=null){
            if(track!=null && track.id.equals(intent.getStringExtra("request"))){
                if((ACTION+STOP).equals(intent.getAction()))finish("stopped");
                else if((ACTION+PLAY).equals(intent.getAction()))resumeEpisode();
                else if((ACTION+PAUSE).equals(intent.getAction()))pauseFor("P2");
            }
        } else if(intent!=null && pending!=null && pending.id.equals(intent.getStringExtra("request"))){
            Track t=pending;pending=null;open(t);
        }
        if(track==null)stopSelfResult(startId);
        return START_NOT_STICKY;
    }
    private void open(Track t){
        capture();clear(t.car!=null);current=this;track=t;
        if(t.car!=null){
            holdBrowser();
            t.sync=new CarSync(this,t.car,()->{if(track==t)finish("stopped");});
        }
        t.state.sleep(now(),t.sleep);
        try{
            lastLabel=null;metadataLength=Long.MIN_VALUE;buffering=true;ready=false;
            report("opening");
            if(t.car==null||RadioService.carToken()==null)media.setActive(true);
            prepare();schedule();
        }catch(RuntimeException e){finish("error");}
    }
    private CompletableFuture<byte[]> read(Track source,long offset,int count){
        CompletableFuture<byte[]> f=new CompletableFuture<>();
        ui.post(()->{
            Observer o=observer.get();
            if(o==null||track!=source)f.cancel(false);
            else o.chunk(source.id,offset,count,f);
        });
        return f;
    }
    private void prepare(){
        ui.removeCallbacks(reconnect);
        if(track==null || track.state.ended || track.state.paused)return;
        if(!audio.request()){pauseFor("P8");return;}
        if(!audio.focus.audible())return;
        release();ready=false;buffering=true;stableSince=0;
        final Track t=track;
        try{
            final ExoPlayer ex=new ExoPlayer.Builder(this)
                .setMediaSourceFactory(new DefaultMediaSourceFactory(this,
                    new DefaultExtractorsFactory().setConstantBitrateSeekingEnabled(true)))
                .setAudioAttributes(new AudioAttributes.Builder().setUsage(C.USAGE_MEDIA)
                    .setContentType(C.AUDIO_CONTENT_TYPE_SPEECH).build(),false)
                .setWakeMode(t.local?C.WAKE_MODE_LOCAL:C.WAKE_MODE_NETWORK).build();
            player=ex;
            ex.setVolume(audio.focus.level(t.state.volume));
            ex.setPlaybackSpeed(t.state.speed);
            ex.addListener(new Player.Listener(){
                @Override public void onPlayerError(PlaybackException e){
                    ui.post(()->{if(ex==player)failed(e);});
                }
                @Override public void onPlaybackStateChanged(int state){
                    if(player!=ex)return;
                    if(state==Player.STATE_ENDED){ui.post(()->{if(ex==player)ended();});return;}
                    if(state==Player.STATE_READY){ready=true;buffering=false;report("ready");}
                    else if(state==Player.STATE_BUFFERING){buffering=true;report("waiting");}
                }
                @Override public void onIsPlayingChanged(boolean value){
                    if(ex!=player)return;
                    meter(value,false);
                    stableSince=value?now():0;
                    if(value){buffering=false;report("playing");}
                }
                @Override public void onPlayWhenReadyChanged(boolean value,int reason){
                    // Temporary focus suspension is not an explicit pause.
                    if(!value && !t.state.paused && audio.focus.audible()){
                        ui.post(()->{
                            if(ex==player && !ex.getPlayWhenReady() && !t.state.paused && audio.focus.audible())
                                pauseFor("P6");
                        });
                    }
                }
            });
            if(t.local){
                ProgressiveMediaSource.Factory factory=new ProgressiveMediaSource.Factory(
                    ()->new LocalEpisode(t.bytes,(offset,count)->read(t,offset,count)),
                    new DefaultExtractorsFactory().setConstantBitrateSeekingEnabled(true));
                ex.setMediaSource(factory.createMediaSource(MediaItem.fromUri(LocalEpisode.SOURCE)),t.state.at);
            }else ex.setMediaItem(MediaItem.fromUri(t.url),t.state.at);
            ex.prepare();
            if(!t.state.paused)ex.play();
        }catch(RuntimeException e){finish("error");}
    }
    private void failed(PlaybackException error){
        capture();
        boolean network=error.errorCode==PlaybackException.ERROR_CODE_IO_NETWORK_CONNECTION_FAILED ||
            error.errorCode==PlaybackException.ERROR_CODE_IO_NETWORK_CONNECTION_TIMEOUT ||
            error.errorCode==PlaybackException.ERROR_CODE_IO_UNSPECIFIED;
        long wait=network && !track.local?track.state.retry():0;
        if(wait==0){finish("error");return;}
        release();buffering=true;report("waiting");ui.postDelayed(reconnect,wait);
    }
    private void pauseFor(String reason){
        if(track==null || track.state.ended || track.state.paused)return;
        track.state.reason=reason;
        track.state.pause(now());
        apply("pause");
    }
    private void focusChanged(EpisodeFocus.Action action){
        if(track==null || track.state.ended || track.state.paused)return;
        if(track.state.expired(now())){tick();return;}
        switch(action){
            case PAUSE:pauseFor("P3");break;
            case SUSPEND:
                track.state.reason="P7";
                ui.removeCallbacks(reconnect);
                if(player!=null)player.pause();
                report("interrupted");schedule();break;
            case RESTORE:
                track.state.reason="";
                if(player==null)prepare();
                else {
                    player.setVolume(audio.focus.level(track.state.volume));
                    player.play();
                }
                report("sync");schedule();break;
            case VOLUME:
                if(player!=null)player.setVolume(audio.focus.level(track.state.volume));
                break;
            default:break;
        }
    }
    private void apply(String action){
        if(track==null)return;
        EpisodePlan p=track.state;
        if(p.expired(now())){tick();return;}
        if("pause".equals(action)){
            audio.release();ui.removeCallbacks(reconnect);
        }
        if("resume".equals(action)){
            if(!audio.request()){pauseFor("P8");return;}
            if(audio.focus.waiting()){p.reason="P7";report("interrupted");return;}
        }
        if(player!=null){
            if("resume".equals(action) && player.getPlaybackState()==Player.STATE_ENDED){
                p.at=0;player.seekTo(0);player.prepare();
            }
            if("seek".equals(action))player.seekTo(p.at);
            if("pause".equals(action))player.pause();
            if("resume".equals(action)){
                player.setVolume(audio.focus.level(p.volume));
                player.play();
            }
            if("rate".equals(action))player.setPlaybackSpeed(p.speed);
            if("volume".equals(action))player.setVolume(audio.focus.level(p.volume));
        }else if(p.paused)ui.removeCallbacks(reconnect);
        else if("resume".equals(action))prepare();
        report("seek".equals(action)?"seeked":"sync");schedule();
    }
    private void resumeEpisode(){
        if(track==null || track.state.ended || !track.state.paused)return;
        track.state.resume();
        apply("resume");
    }
    private void jump(long position){
        if(track==null || track.state.ended)return;
        track.state.at=track.state.bound(position);apply("seek");
    }
    private void capture(){
        if(player!=null && ready && track!=null && !track.state.ended)
            track.state.position(player.getCurrentPosition(),player.getDuration());
    }
    private void ended(){
        if(track==null || track.state.ended || track.state.paused)return;
        if(track.state.expired(now())){tick();return;}
        capture();track.state.end(now());audio.release();release();report("ended");
        if(track.car!=null)RadioService.carPodcastEnded(track.id);
        schedule();
    }
    private void tick(){
        if(track==null)return;
        EpisodePlan p=track.state;
        if(p.idleUntil>0 && now()>=p.idleUntil){finish("stopped");return;}
        if(!p.ended && p.expired(now())){
            p.deadline=0;p.reason="P5";p.pause(now());audio.release();if(player!=null)player.pause();
            ui.removeCallbacks(reconnect);report("sleep");
        }else if(!p.ended && !p.paused){
            if(stableSince>0 && now()-stableSince>=15000)p.attempts=0;
            report("time");
        }else if(track.car!=null&&!p.ended)report("time");
        schedule();
    }
    private void schedule(){
        ui.removeCallbacks(timer);
        if(track==null)return;
        EpisodePlan p=track.state;
        long ms=p.idleUntil!=0?p.idleUntil-now():1000;
        if(!p.ended && p.deadline>0)ms=Math.min(ms,p.deadline-now());
        if(track.car!=null&&!p.ended)ms=Math.min(ms,30000);
        ui.postDelayed(timer,Math.max(1,ms));
    }
    private PendingIntent action(String action,int request){
        return PendingIntent.getService(this,request,new Intent(this,PodcastService.class)
             .setAction(ACTION+action).putExtra("request",track.id),PendingIntent.FLAG_IMMUTABLE|PendingIntent.FLAG_UPDATE_CURRENT);
    }
    private void report(String event){
        if(track==null)return;
        capture();
        EpisodePlan p=track.state;
        boolean playing=player!=null&&player.isPlaying();
        meter(playing,p.ended);
        boolean held=audio.focus.waiting();
        p.ready=ready;p.playing=playing;
        String phase=p.ended?"ended":p.paused?"paused":held?"interrupted":playing?"playing":buffering?"buffering":"waiting";
        int state=p.ended?PlaybackState.STATE_STOPPED:(p.paused||held)?PlaybackState.STATE_PAUSED:playing?PlaybackState.STATE_PLAYING:PlaybackState.STATE_BUFFERING;
        if(metadataLength!=p.duration){
            metadataLength=p.duration;
            media.setMetadata(new MediaMetadata.Builder()
                    .putString(MediaMetadata.METADATA_KEY_TITLE,track.title)
                    .putString(MediaMetadata.METADATA_KEY_ARTIST,track.show)
                    .putLong(MediaMetadata.METADATA_KEY_DURATION,p.duration)
                    .putBitmap(MediaMetadata.METADATA_KEY_ALBUM_ART,BitmapFactory.decodeResource(getResources(),R.drawable.planet)).build());
        }
        media.setPlaybackState(new PlaybackState.Builder()
            .setActions(PlaybackState.ACTION_STOP | PlaybackState.ACTION_PLAY | PlaybackState.ACTION_PAUSE |
                  PlaybackState.ACTION_PLAY_PAUSE | PlaybackState.ACTION_SEEK_TO | PlaybackState.ACTION_REWIND | PlaybackState.ACTION_FAST_FORWARD)
            .addCustomAction(STOP,"Detener",R.drawable.ic_stop)
            .setState(state,p.at,playing?p.speed:0).build());
        MediaSession.Token noticeToken=media.getSessionToken();
        if(track.car!=null){
            RadioService.carPodcastUpdate(track.id,track.car,p,state);
            MediaSession.Token carToken=RadioService.carToken();
            if(carToken!=null){noticeToken=carToken;media.setActive(false);}
            else media.setActive(true);
            if(track.sync!=null){
                long total=track.listening.sample(now(),playing);
                boolean force="ended".equals(event)||"seeked".equals(event)||(p.paused&&!phase.equals(lastLabel))||"sleep".equals(event);
                if(p.ended)track.sync.close(total,p.at,p.duration,ready,true);
                else track.sync.sample(total,p.at,p.duration,ready,false,force);
            }
        }
        if(!phase.equals(lastLabel)){
            lastLabel=phase;
            PendingIntent show=PendingIntent.getActivity(this,2,new Intent(this,RadioActivity.class)
                    .addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP|Intent.FLAG_ACTIVITY_CLEAR_TOP),PendingIntent.FLAG_IMMUTABLE|PendingIntent.FLAG_UPDATE_CURRENT);
            PendingIntent stop=action(STOP,24);
            Notification.Builder b=Build.VERSION.SDK_INT>=26?new Notification.Builder(this,CHANNEL):new Notification.Builder(this);
            Notification n=b.setSmallIcon(R.drawable.ic_radio).setContentTitle(track.title).setContentText(track.show)
                 .setCategory(Notification.CATEGORY_TRANSPORT).setOnlyAlertOnce(true).setOngoing(!p.paused&&!p.ended)
                 .setShowWhen(false).setContentIntent(show).setDeleteIntent(stop)
                 .addAction(p.paused?android.R.drawable.ic_media_play:android.R.drawable.ic_media_pause,
                        p.paused?"Reproducir":"Pausar",action(p.paused?PLAY:PAUSE,p.paused?25:26))
                 .addAction(R.drawable.ic_stop,"Detener",stop)
                 .setStyle(new Notification.MediaStyle().setMediaSession(noticeToken).setShowActionsInCompactView(0,1)).build();
            if(!published){startForeground(NOTICE,n);published=true;}
            else getSystemService(NotificationManager.class).notify(NOTICE,n);
        }
        notifyPage(track,"time".equals(event)?phase:event);
    }
    private void release(){
        meter(false,false);
        ExoPlayer old=player;player=null;
        if(old!=null)old.release();
    }
    private void clear(){clear(false);}
    private void clear(boolean keepBrowser){
        ui.removeCallbacks(timer);ui.removeCallbacks(reconnect);
        if(track!=null&&track.car!=null){
            if(track.sync!=null)track.sync.close(track.listening.sample(now(),false),track.state.at,track.state.duration,ready,track.state.ended);
            RadioService.carPodcastStopped(track.id);
        }
        meter(false,true);track=null;audio.release();release();if(!keepBrowser)releaseBrowser();
    }
    private void finish(String reason){
        capture();Track old=track;clear();
        if(current==this)current=null;
        media.setActive(false);
        if(published){stopForeground(STOP_FOREGROUND_REMOVE);published=false;}
        notifyPage(old,reason);stopSelf();
    }
    @Override public void onTaskRemoved(Intent i){if(track==null||track.car==null)finish("stopped");}
    @Override public void onDestroy(){
        capture();Track old=track;clear();if(current==this)current=null;
        unregisterReceiver(unplugged);media.release();notifyPage(old,"stopped");super.onDestroy();
    }
}
