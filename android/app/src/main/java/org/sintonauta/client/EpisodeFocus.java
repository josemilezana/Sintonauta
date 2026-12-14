// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

/** Focus belongs to a single playback request, independent of screen visibility.
 * A short notification may attenuate the episode. Only a temporary loss can
 * resume automatically. Explicit pause/stop invalidates the old focus owner. */
final class EpisodeFocus {
    enum Event { GAIN, DUCK, TRANSIENT, LOSS }
    enum Action { NONE, VOLUME, SUSPEND, RESTORE, PAUSE }
    private boolean owned, interrupted, quiet;
    boolean active(){return owned;}
    boolean waiting(){return owned && interrupted;}
    boolean audible(){return owned && !interrupted;}
    float level(float volume){return quiet ? volume * .24f : volume;}
    void granted(){owned=true;interrupted=quiet=false;}
    void clear(){owned=interrupted=quiet=false;}
    Action change(Event event){
        if(!owned)return Action.NONE;
        switch(event){
            case LOSS:
                clear();
                return Action.PAUSE;
            case TRANSIENT:
                if(interrupted)return Action.NONE;
                interrupted=true;
                quiet=false;
                return Action.SUSPEND;
            case DUCK:
                if(interrupted || quiet)return Action.NONE;
                quiet=true;
                return Action.VOLUME;
            case GAIN:
                boolean resume=interrupted, restore=quiet;
                interrupted=quiet=false;
                return resume?Action.RESTORE:restore?Action.VOLUME:Action.NONE;
            default:return Action.NONE;
        }
    }
}
