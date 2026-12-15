// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

/** Monotonic wall-clock time in Media3's isPlaying state. Never use seek position. */
final class ListeningClock {
    private long total, last=-1;
    private boolean running;
    long sample(long now, boolean next){
        if(last>=0 && now>=last && running)total+=now-last;
        last=now;running=next;return total;
    }
}
