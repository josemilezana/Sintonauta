package org.sintonauta.client;

import static org.sintonauta.client.EpisodeFocus.Event.*;
import static org.sintonauta.client.EpisodeFocus.Action.*;
public final class EpisodeFocusTest {
    static int checks;
    static void yes(boolean value){
        if(!value)throw new AssertionError(checks);
        ++checks;
    }
    public static void main(String[] args){
        EpisodeFocus f=new EpisodeFocus();
        yes(f.change(GAIN)==NONE && !f.audible());
        f.granted();
        yes(f.audible());
        yes(f.change(DUCK)==VOLUME && f.audible() && f.level(.9f)<.9f);
        yes(f.change(DUCK)==NONE);
        yes(f.change(GAIN)==VOLUME && f.level(.7f)==.7f && f.audible());
        yes(f.change(TRANSIENT)==SUSPEND && f.waiting() && !f.audible());
        yes(f.change(TRANSIENT)==NONE && f.waiting());
        yes(f.change(DUCK)==NONE && f.waiting());
        yes(f.change(GAIN)==RESTORE && f.audible());
        yes(f.change(GAIN)==NONE);
        for(int i=0;i<5;i++){
            // A manual stop, a pause, unplugging, a timer and a new selection release focus.
            yes(f.change(TRANSIENT)==SUSPEND);
            f.clear();
            yes(f.change(GAIN)==NONE && !f.audible());
            f.granted();
        }
        yes(f.change(DUCK)==VOLUME);
        yes(f.change(TRANSIENT)==SUSPEND && f.level(.5f)==.5f);
        yes(f.change(LOSS)==PAUSE && !f.audible() && !f.waiting());
        yes(f.change(GAIN)==NONE && !f.audible());
        f.granted();
        yes(f.change(LOSS)==PAUSE && !f.active());
        yes(f.change(GAIN)==NONE);
        System.out.println("OK: "+checks+" comprobaciones de foco de audio");
    }
}
