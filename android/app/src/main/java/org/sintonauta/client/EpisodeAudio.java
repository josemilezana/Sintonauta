// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

import android.content.Context;
import android.media.AudioAttributes;
import android.media.AudioFocusRequest;
import android.media.AudioManager;
import android.os.Build;
import android.os.Handler;

/** All callbacks on the main looper. A delayed callback from an old request
 * can never start the next programme, or undo a user pause. */
final class EpisodeAudio {
    interface Listener { void change(EpisodeFocus.Action action); }
    private final AudioManager manager;
    private final Handler ui;
    private final Listener listener;
    final EpisodeFocus focus=new EpisodeFocus();
    private AudioManager.OnAudioFocusChangeListener owner;
    private AudioFocusRequest modern;
    EpisodeAudio(Context context,Handler ui,Listener listener){
        manager=context.getSystemService(AudioManager.class);
        this.ui=ui;this.listener=listener;
    }
    private void update(int kind){
        EpisodeFocus.Event event;
        switch(kind){
            case AudioManager.AUDIOFOCUS_GAIN:event=EpisodeFocus.Event.GAIN;break;
            case AudioManager.AUDIOFOCUS_LOSS_TRANSIENT_CAN_DUCK:event=EpisodeFocus.Event.DUCK;break;
            case AudioManager.AUDIOFOCUS_LOSS_TRANSIENT:event=EpisodeFocus.Event.TRANSIENT;break;
            case AudioManager.AUDIOFOCUS_LOSS:event=EpisodeFocus.Event.LOSS;break;
            default:return;
        }
        listener.change(focus.change(event));
    }
    boolean request(){
        if(focus.active())return true;
        owner=new AudioManager.OnAudioFocusChangeListener(){
            @Override public void onAudioFocusChange(int change){
                if(owner==this)update(change);
            }
        };
        try {
            int result;
            if(Build.VERSION.SDK_INT>=26){
                modern=new AudioFocusRequest.Builder(AudioManager.AUDIOFOCUS_GAIN)
                    .setAudioAttributes(new AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_MEDIA)
                        .setContentType(AudioAttributes.CONTENT_TYPE_SPEECH).build())
                    .setWillPauseWhenDucked(false)
                    .setOnAudioFocusChangeListener(owner,ui).build();
                result=manager.requestAudioFocus(modern);
            }else result=manager.requestAudioFocus(owner,AudioManager.STREAM_MUSIC,AudioManager.AUDIOFOCUS_GAIN);
            if(result==AudioManager.AUDIOFOCUS_REQUEST_GRANTED){focus.granted();return true;}
        }catch(RuntimeException ignored){}
        release();return false;
    }
    void release(){
        AudioManager.OnAudioFocusChangeListener old=owner;
        owner=null;focus.clear();
        try {
            if(Build.VERSION.SDK_INT>=26 && modern!=null)manager.abandonAudioFocusRequest(modern);
            else if(old!=null)manager.abandonAudioFocus(old);
        }catch(RuntimeException ignored){}
        modern=null;
    }
}
