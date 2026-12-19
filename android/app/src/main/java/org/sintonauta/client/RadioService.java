// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

import android.app.*;
import android.content.*;
import android.graphics.BitmapFactory;
import android.graphics.Bitmap;
import android.util.Log;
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
    private static CarCatalog.Selection pendingCarRadio;
    private CarSync carSync;
    private CarCatalog.Selection carPlaying;
    private String carPodcastId,carPodcastMediaId;
    private long carPodcastLength=-1;
    private boolean carPodcastQueue;
    private static final long PODCAST_ACTIONS=PlaybackStateCompat.ACTION_SEEK_TO|PlaybackStateCompat.ACTION_REWIND|
        PlaybackStateCompat.ACTION_FAST_FORWARD|PlaybackStateCompat.ACTION_SKIP_TO_NEXT|PlaybackStateCompat.ACTION_SKIP_TO_PREVIOUS;
    private static final long RADIO_STEPS=PlaybackStateCompat.ACTION_SKIP_TO_NEXT|PlaybackStateCompat.ACTION_SKIP_TO_PREVIOUS;
    static MediaSession.Token carToken(){
        return browser==null?null:(MediaSession.Token)browser.media.getSessionToken().getToken();
    }
    static void stopRadioForCarPodcast(){
        if(browser!=null)browser.lastCar=null;
        if(wanted!=null)cancel(wanted);
    }
    static void carPodcastUpdate(String job,CarCatalog.Selection selected,EpisodePlan p,int state){
        RadioService b=browser;if(b==null||b.destroyed)return;
        CarCatalog.Item item=selected.item;
        if(!Objects.equals(b.carPodcastId,job)||b.carPodcastLength!=p.duration){
            b.carPodcastId=job;b.carPodcastMediaId=item.mediaId();b.carPodcastLength=p.duration;b.carPodcastQueue=item.queue;
            MediaMetadataCompat.Builder data=new MediaMetadataCompat.Builder()
                .putString(MediaMetadataCompat.METADATA_KEY_MEDIA_ID,item.mediaId())
                .putString(MediaMetadataCompat.METADATA_KEY_TITLE,item.title)
                .putString(MediaMetadataCompat.METADATA_KEY_ARTIST,item.subtitle)
                .putLong(MediaMetadataCompat.METADATA_KEY_DURATION,p.duration);
            data.putBitmap(MediaMetadataCompat.METADATA_KEY_ALBUM_ART,item.image!=null?item.image:BitmapFactory.decodeResource(b.getResources(),R.drawable.planet));
            b.media.setMetadata(data.build());
        }
        long actions=CAR_ACTIONS|PODCAST_ACTIONS;

        b.media.setPlaybackState(new PlaybackStateCompat.Builder().setActions(actions)
            .setState(state,p.at,p.playing?p.speed:0).build());
        b.media.setActive(true);
    }
    static void carPodcastStopped(String job){
        RadioService b=browser;
        if(b==null||!Objects.equals(b.carPodcastId,job))return;
        b.carPodcastId=null;b.carPodcastMediaId=null;b.carPodcastLength=-1;b.carPodcastQueue=false;
        if(!b.plan.active()){b.idleState();b.media.setActive(false);}
    }
    static void carPodcastEnded(String job){
        RadioService b=browser;
        if(b!=null&&Objects.equals(b.carPodcastId,job)&&b.carPodcastMediaId!=null&&
           b.carPodcastQueue&&CarCatalog.queryFor(b.carPodcastMediaId,true)!=null)b.selectCar(b.carPodcastMediaId,true,job);
    }
    private static final boolean CAR=true;
    private static final String REQUEST_KEY=UUID.randomUUID().toString();
    private static boolean carJob(String value){return value!=null&&value.startsWith("car-");}
    static void invalidateCar(){
        CarSync.invalidateAll();
        RadioService b=browser;
        if(b!=null){
            b.authGeneration++;b.clearArtwork();b.clearCarSelection();
            b.notifyChildrenChanged(CarDial.ROOT);b.notifyChildrenChanged(CarDial.RADIO);
            b.notifyChildrenChanged(CarCatalog.SHOWS);b.notifyChildrenChanged(CarCatalog.RESUME);b.notifyChildrenChanged(CarCatalog.QUEUE);b.notifyChildrenChanged(CarCatalog.NEWS);b.notifyChildrenChanged(CarCatalog.HABITUAL);b.notifyChildrenChanged(CarCatalog.FAVORITES);
        }
        pendingCarRadio=null;
        PodcastService.cancelCar();
        if(carJob(wanted))cancel(wanted);
    }
    static void cancelForPodcast(){
        RadioService b=browser;
        if(b!=null)b.clearCarSelection();
        if(wanted!=null)cancel(wanted);
    }
    static void refreshCarDial(){if(browser!=null){
        browser.notifyChildrenChanged(CarDial.ROOT);browser.notifyChildrenChanged(CarDial.RADIO);
        browser.notifyChildrenChanged(CarCatalog.SHOWS);browser.notifyChildrenChanged(CarCatalog.RESUME);browser.notifyChildrenChanged(CarCatalog.QUEUE);browser.notifyChildrenChanged(CarCatalog.NEWS);browser.notifyChildrenChanged(CarCatalog.HABITUAL);browser.notifyChildrenChanged(CarCatalog.FAVORITES);
    }}
    private static String wanted;
    static void listen(Observer o){ observer=new WeakReference<>(o); }
    static void detach(Observer o){ if(observer.get()==o)observer.clear(); }
    static void send(String id,String phase){
        Observer o=observer.get();
        if(o!=null && id!=null)o.state(id,phase);
    }
    // Requests and callbacks share the main thread. A queued start cannot revive a cancelled station.
    static void request(Context c,Intent intent,String id){
        if(!carJob(id)){pendingCarRadio=null;if(browser!=null)browser.clearCarSelection();}
        PodcastService.cancelForRadio();
        wanted=id;
        intent.putExtra("internalRequest",REQUEST_KEY);
        try {
            if(Build.VERSION.SDK_INT>=26)c.startForegroundService(intent);
            else c.startService(intent);
        } catch(RuntimeException e) {
            wanted=null;pendingCarRadio=null;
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
        if(carSync!=null){
            if(end){CarSync sync=carSync;carSync=null;sync.close(total,0,0,false,false);}
            else carSync.sample(total,0,0,false,false,false);
        }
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
    private final ExecutorService catalog=new ThreadPoolExecutor(2,2,0L,TimeUnit.MILLISECONDS,
        new ArrayBlockingQueue<>(4));
    private final ExecutorService artworkJobs=new ThreadPoolExecutor(1,1,0L,TimeUnit.MILLISECONDS,new ArrayBlockingQueue<>(4));
    private final LinkedHashMap<String,Bitmap> artCache=new LinkedHashMap<>();
    private final Set<String> artInFlight=new HashSet<>();
    private final LinkedHashSet<String> artAttempted=new LinkedHashSet<>();
    private CarDial.Request artSession;
    private void clearArtwork(){artCache.clear();artAttempted.clear();artInFlight.clear();artSession=null;}
    private void alignArtwork(CarDial.Request request){
        if(artSession==null||!artSession.url.equals(request.url)||!artSession.cookie.equals(request.cookie)){
            clearArtwork();artSession=request;
        }
    }
    private void setCachedArt(CarCatalog.Item item){
        if(artSession!=null&&CarDial.sameSession(this,artSession))item.image=artCache.get(item.logo);
    }
    private void loadArtwork(String parent,List<CarCatalog.Item> rows){
        final CarDial.Request request;
        try{request=CarDial.request(this);}catch(CarDial.Failure e){return;}
        alignArtwork(request);
        final CarDial.Request owner=artSession;
        final List<CarCatalog.Item> missing=new ArrayList<>();
        for(CarCatalog.Item row:rows){
            if(row.logo.isEmpty()||artAttempted.contains(row.logo)||!artInFlight.add(row.logo))continue;
            missing.add(row);
        }
        if(missing.isEmpty())return;
        try{
            artworkJobs.execute(()->{
                CarCatalog.artwork(request,missing);
                browseUi.post(()->{
                    if(destroyed||artSession!=owner||!CarDial.sameSession(this,request))return;
                    boolean changed=false;
                    for(CarCatalog.Item row:missing){
                        artInFlight.remove(row.logo);artAttempted.add(row.logo);
                        if(row.image!=null){artCache.put(row.logo,row.image);changed=true;}
                    }
                    while(artCache.size()>256)artCache.remove(artCache.keySet().iterator().next());
                    while(artAttempted.size()>512)artAttempted.remove(artAttempted.iterator().next());
                    if(changed)notifyChildrenChanged(parent);
                });
            });
        }catch(RejectedExecutionException e){for(CarCatalog.Item row:missing)artInFlight.remove(row.logo);}
    }
    private int authGeneration,carGeneration;
    private boolean destroyed;
    private String lastCar;
    private void clearCarSelection(){
        carGeneration++;lastCar=null;
        if(!plan.active()&&carPodcastId==null){idleState();media.setActive(false);}
    }
    private static final long CAR_ACTIONS=PlaybackStateCompat.ACTION_PLAY_FROM_MEDIA_ID|
        PlaybackStateCompat.ACTION_PLAY|PlaybackStateCompat.ACTION_PLAY_PAUSE|
        PlaybackStateCompat.ACTION_PAUSE|PlaybackStateCompat.ACTION_STOP|PlaybackStateCompat.ACTION_PLAY_FROM_SEARCH;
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
        if(!allowed(pkg,uid))return null;
        Bundle extras=new Bundle();extras.putBoolean("android.media.browse.SEARCH_SUPPORTED",true);
        return new BrowserRoot(CarDial.ROOT,extras);
    }
    private MediaBrowserCompat.MediaItem folder(String id,String name){
        return new MediaBrowserCompat.MediaItem(new MediaDescriptionCompat.Builder()
            .setMediaId(id).setTitle(name).build(),MediaBrowserCompat.MediaItem.FLAG_BROWSABLE);
    }
    private MediaBrowserCompat.MediaItem item(CarCatalog.Item row,boolean folder){
        MediaDescriptionCompat.Builder description=new MediaDescriptionCompat.Builder()
            .setMediaId(folder?CarCatalog.SHOW+row.id+":1:0":row.mediaId())
            .setTitle(row.title).setSubtitle(row.episode()&&row.position>0?row.subtitle+" · "+String.format(Locale.ROOT,"%d:%02d",row.position/60,row.position%60):row.subtitle);
        if(row.image!=null)description.setIconBitmap(row.image);
        else description.setIconUri(Uri.parse("android.resource://"+getPackageName()+"/"+R.drawable.planet));
        return new MediaBrowserCompat.MediaItem(description.build(),folder?MediaBrowserCompat.MediaItem.FLAG_BROWSABLE:MediaBrowserCompat.MediaItem.FLAG_PLAYABLE);
    }
    private interface Load<T>{T run(CarDial.Request request)throws Exception;}
    private <T> void loadCar(Load<T> loader,Consumer<T> done,Consumer<String> error){
        final CarDial.Request request;
        final int generation=authGeneration;
        try{request=CarDial.request(this);}
        catch(CarDial.Failure e){if(BuildConfig.DEBUG)Log.w("SintonautaAuto","Catalogue request not ready");error.accept(e.getMessage());return;}
        try{
            catalog.execute(()->{
                T rows=null;String problem=null;
                try{rows=loader.run(request);}
                catch(CarDial.Failure e){if(BuildConfig.DEBUG)Log.w("SintonautaAuto","Catalogue HTTP/session failure");problem=e.getMessage();}
                catch(Exception e){if(BuildConfig.DEBUG)Log.w("SintonautaAuto","Catalogue failure: "+e.getClass().getSimpleName());problem="No se pudo consultar Sintonauta. Reintenta.";}
                final T loaded=rows;final String message=problem;
                browseUi.post(()->{
                    if(destroyed||generation!=authGeneration||!CarDial.sameSession(this,request)){
                        error.accept("La sesión ha cambiado. Abre Sintonauta en el móvil.");return;
                    }
                    if(message!=null)error.accept(message);else done.accept(loaded);
                });
            });
        }catch(RejectedExecutionException e){error.accept("La biblioteca no está disponible.");}
    }
    private int number(String value,int min,int max){
        try{int n=Integer.parseInt(value);return n>=min&&n<=max?n:-1;}catch(RuntimeException e){return -1;}
    }
    @Override public void onLoadChildren(String parent,Result<List<MediaBrowserCompat.MediaItem>> result){
        if(CarDial.ROOT.equals(parent)){
            result.sendResult(Arrays.asList(folder(CarCatalog.RESUME,"Continuar escuchando"),folder(CarDial.RADIO,"Mis emisoras"),
                folder(CarCatalog.NEWS,"Nuevos episodios"),folder(CarCatalog.SHOWS,"Mis podcasts"),
                folder(CarCatalog.QUEUE,"Escuchar después"),folder(CarCatalog.QUICK,"Accesos rápidos")));return;
        }
        if(CarCatalog.QUICK.equals(parent)){
            result.sendResult(Arrays.asList(folder(CarCatalog.HABITUAL,"Mis emisoras habituales"),folder(CarCatalog.FAVORITES,"Episodios favoritos")));return;
        }
        if(parent==null){result.sendResult(Collections.emptyList());return;}
        String query=null, prefix=null;int offset=0,page=1;boolean shows=false;
        for(String base:new String[]{CarDial.RADIO,CarCatalog.SHOWS,CarCatalog.QUEUE,CarCatalog.RESUME,CarCatalog.NEWS,CarCatalog.HABITUAL,CarCatalog.FAVORITES}){
            if(parent.equals(base)||parent.startsWith(base+":")){
                offset=parent.equals(base)?0:number(parent.substring(base.length()+1),0,5000);
                if(offset<0||offset%CarCatalog.PAGE!=0)break;
                shows=base.equals(CarCatalog.SHOWS);prefix=base;
                query="op="+(base.equals(CarDial.RADIO)?"stations":shows?"shows":base.equals(CarCatalog.QUEUE)?"queue":base.equals(CarCatalog.NEWS)?"news":base.equals(CarCatalog.HABITUAL)?"habitual":base.equals(CarCatalog.FAVORITES)?"favorites":"resume")+"&offset="+offset;break;
            }
        }
        if(parent.startsWith(CarCatalog.SHOW)){
            String[] parts=parent.substring(CarCatalog.SHOW.length()).split(":",-1);
            if(parts.length==3&&CarCatalog.validId(parts[0])){
                page=number(parts[1],1,5000);offset=number(parts[2],0,5000);
                if(page>0&&offset>=0&&offset%CarCatalog.PAGE==0){
                    prefix=CarCatalog.SHOW+parts[0];query="op=episodes&show="+parts[0]+"&page="+page+"&offset="+offset;
                }
            }
        }
        if(query==null){result.sendResult(Collections.emptyList());return;}
        final String requestQuery=query, root=prefix;
        final boolean showFolders=shows,episodeFolder=root.startsWith(CarCatalog.SHOW);
        final int currentPage=page,currentOffset=offset;
        result.detach();
        loadCar(request->CarCatalog.page(request,requestQuery),rows->{
            List<MediaBrowserCompat.MediaItem> items=new ArrayList<>();
            for(CarCatalog.Item row:rows.items)if(showFolders||row.playable()){setCachedArt(row);items.add(item(row,showFolders));}
            if(rows.next>currentOffset&&rows.next<=5000&&rows.next%CarCatalog.PAGE==0)
                items.add(folder(root+(episodeFolder?":"+currentPage:"")+":"+rows.next,"Ver más"));
            else if(episodeFolder&&rows.nextPage>currentPage&&rows.nextPage<=5000)
                items.add(folder(root+":"+rows.nextPage+":0","Episodios anteriores"));
            if(items.isEmpty())items.add(folder("car-empty",CarCatalog.NEWS.equals(root)?"Actualiza Inicio desde Sintonauta en el móvil":"No hay contenido disponible"));
            result.sendResult(items);
            if(BuildConfig.DEBUG)Log.i("SintonautaAuto","Browse delivered "+items.size()+" rows");
            // Optional images never delay Android Auto's browse result.
            loadArtwork(parent,rows.items);
        },message->{
            result.sendResult(Collections.singletonList(folder("car-empty",message)));
        });
    }
    @Override public void onSearch(String query,Bundle extras,Result<List<MediaBrowserCompat.MediaItem>> result){
        try {
            MediaSessionManager.RemoteUserInfo remote=getCurrentBrowserInfo();
            if(!allowed(remote.getPackageName(),remote.getUid())){result.sendResult(Collections.emptyList());return;}
        }catch(RuntimeException e){result.sendResult(Collections.emptyList());return;}
        result.detach();
        loadCar(request->CarCatalog.search(request,query),rows->{
            List<MediaBrowserCompat.MediaItem> items=new ArrayList<>();
            for(CarCatalog.Item row:rows.items)if(row.playable()){setCachedArt(row);items.add(item(row,false));}
            result.sendResult(items);
        },message->result.sendResult(Collections.emptyList()));
    }
    private void voice(String query){
        final int generation=++carGeneration;
        final boolean idle=!plan.active()&&!PodcastService.carActive();
        if(idle)media.setPlaybackState(new PlaybackStateCompat.Builder().setActions(CAR_ACTIONS)
            .setState(PlaybackStateCompat.STATE_CONNECTING,0,0).build());
        loadCar(request->CarCatalog.search(request,query),rows->{
            if(destroyed||generation!=carGeneration)return;
            if(rows.direct&&!rows.items.isEmpty()&&rows.items.get(0).playable())
                selectCar(rows.items.get(0).mediaId(),false,null);
            else carError(rows.items.isEmpty()?"No he encontrado ese contenido en tu biblioteca.":"Hay varias coincidencias. Elige desde la biblioteca.");
        },message->{if(!destroyed&&generation==carGeneration)carError(message);});
    }
    private void step(boolean forward){
        if(!controllerAllowed())return;
        if(carPodcastMediaId!=null&&PodcastService.carActive()){
            if(carPodcastQueue){
                String query=CarCatalog.stepQuery(carPodcastMediaId,forward);
                if(query!=null)selectQuery(query,carPodcastId,true);
            }else PodcastService.carSeek(forward?30000:-30000,true);
        }else if(lastCar!=null&&lastCar.startsWith(CarDial.STATION)){
            String query=CarCatalog.stepQuery(lastCar,forward);
            if(query!=null)selectQuery(query,null,true);
        }
    }
    private void carError(String message){
        if(destroyed||plan.active()||PodcastService.carActive())return;
        media.setPlaybackState(new PlaybackStateCompat.Builder().setActions(CAR_ACTIONS)
            .setState(PlaybackStateCompat.STATE_ERROR,0,0).setErrorMessage(message).build());
    }
    private void selectCar(String mediaId,boolean next,String fromJob){
        if(!CAR)return;
        String query=CarCatalog.queryFor(mediaId,next);if(query==null)return;
        selectQuery(query,next?fromJob:null,next);
    }
    private void selectQuery(String query,String fromJob,boolean quiet){
        final int selection=++carGeneration;
        loadCar(request->CarCatalog.select(request,query),selected->{
            if(destroyed||selection!=carGeneration||fromJob!=null&&!PodcastService.carMatches(fromJob))return;
            CarCatalog.Item row=selected.item;setCachedArt(row);
            String job="car-"+UUID.randomUUID();
            if(row.episode()){
                lastCar=null;PodcastService.Track track=new PodcastService.Track();
                track.id=job;track.title=row.title;track.show=row.subtitle;track.url=row.url;track.car=selected;
                track.state.at=row.position*1000;track.state.speed=1f;track.state.volume=1f;
                PodcastService.start(this,track);
            }else{
                lastCar=row.mediaId();pendingCarRadio=selected;
                request(this,new Intent(this,RadioService.class).putExtra("id",job)
                    .putExtra("name",row.title).putExtra("carStation",row.id)
                    .putExtra("urls",new String[]{row.url}).putExtra("hls",new boolean[]{"hls".equals(row.type)}).putExtra("volume",0.8f),job);
            }
        },message->{if(!destroyed&&selection==carGeneration&&!quiet)carError(message);});
    }
    private void idleState(){
        if(lastCar==null)media.setMetadata(null);
        long actions=CAR?(CAR_ACTIONS|(lastCar!=null&&lastCar.startsWith(CarDial.STATION)?RADIO_STEPS:0)):PlaybackStateCompat.ACTION_STOP|PlaybackStateCompat.ACTION_PAUSE;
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
            @Override public void onPause(){
                carGeneration++;
                if(PodcastService.carActive()){PodcastService.carPause();return;}
                if(carJob(wanted))wanted=null;finishRadio("stopped");
            }
            @Override public void onStop(){
                carGeneration++;lastCar=null;
                if(PodcastService.carActive()){PodcastService.cancelCar();return;}
                if(carJob(wanted))wanted=null;finishRadio("stopped");
            }
            @Override public void onPlay(){
                if(PodcastService.carActive()){PodcastService.carResume();return;}
                if(plan.active())check();
                else if(lastCar!=null&&controllerAllowed())selectCar(lastCar,false,null);
                else if(controllerAllowed())voice("");
            }
            @Override public void onPlayFromSearch(String query,Bundle extras){
                if(!controllerAllowed())return;
                if(CarCatalog.queryText(query).isEmpty()&&(PodcastService.carActive()||plan.active()||lastCar!=null)){onPlay();return;}
                voice(query);
            }
            @Override public void onSeekTo(long ms){PodcastService.carSeek(ms,false);}
            @Override public void onRewind(){PodcastService.carSeek(-30000,true);}
            @Override public void onFastForward(){PodcastService.carSeek(30000,true);}
            @Override public void onSkipToNext(){step(true);}
            @Override public void onSkipToPrevious(){step(false);}
            @Override public void onPlayFromMediaId(String mediaId,Bundle extras){
                if(controllerAllowed())selectCar(mediaId,false,null);
            }
            @Override public void onCustomAction(String action,Bundle extra){
                if(STOP.equals(action))onStop();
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
        carPlaying=carJob(id)?pendingCarRadio:null;pendingCarRadio=null;
        if(carPlaying!=null){
            final String job=id;
            carSync=new CarSync(this,carPlaying,()->{if(Objects.equals(id,job)){lastCar=null;finishRadio("stopped");}});
        }
        urls=intent.getStringArrayExtra("urls"); hls=intent.getBooleanArrayExtra("hls");
        volume=intent.getFloatExtra("volume",0.8f);
        phase=null;started=false;lastNet=null;validated=false;
        plan.start(urls.length);
        try {
            media.setMetadata(new MediaMetadataCompat.Builder()
                .putString(MediaMetadataCompat.METADATA_KEY_MEDIA_ID,carJob(id)?CarDial.STATION+intent.getStringExtra("carStation"):id)
                .putString(MediaMetadataCompat.METADATA_KEY_TITLE,title)
                .putString(MediaMetadataCompat.METADATA_KEY_ARTIST,"Sintonauta · Radio")
                .putBitmap(MediaMetadataCompat.METADATA_KEY_ALBUM_ART,carPlaying!=null&&carPlaying.item.image!=null?
                    carPlaying.item.image:BitmapFactory.decodeResource(getResources(),R.drawable.planet)).build());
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
            .setActions(CAR?(CAR_ACTIONS|(carPlaying!=null?RADIO_STEPS:0)):PlaybackStateCompat.ACTION_STOP | PlaybackStateCompat.ACTION_PAUSE)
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
        releasePlayer();carPlaying=null;idleState();media.setActive(lastCar!=null&&!destroyed);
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
        destroyed=true;authGeneration++;carGeneration++;catalog.shutdownNow();artworkJobs.shutdownNow();clearArtwork();
        if(browser==this)browser=null;
        String old=id;meter(false,true);clean();media.release();send(old,"stopped");super.onDestroy();
    }
}
