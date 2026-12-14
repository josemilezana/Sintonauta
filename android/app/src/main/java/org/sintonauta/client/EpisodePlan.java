// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

/** Episode positions are in media milliseconds, deadlines in elapsed real time. */
final class EpisodePlan {
    static final long IDLE = 300000, HANDOFF = 30000;
    static final int CHUNK = 98304;
    long at, duration=-1, deadline, idleUntil, sequence;
    String reason="";
    float speed, volume;
    boolean paused, ended, ready, playing;
    int attempts;
    long bound(long position) {
        return Math.max(0, duration > 0 ? Math.min(duration,position) : position);
    }
    void position(long position, long length) {
        if(length>0)duration=length;
        if(position>=0)at=bound(position);
    }
    void sleep(long now,long remaining) {
        deadline=remaining>0 ? now+Math.min(remaining, 604800000L) : 0;
    }
    boolean expired(long now) {
        return deadline!=0 && now>=deadline;
    }
    void pause(long now) {
        paused=true;
        idleUntil=now+IDLE;
    }
    void resume() { reason=""; paused=false; idleUntil=0; }
    void end(long now) { ended=true; idleUntil=now+HANDOFF; }
    boolean canAdvance(long now) {return ended && now<idleUntil && !expired(now);}
    long retry() {
        if(paused || ended || attempts>=3)return 0;
        return new long[]{1500,5000,15000}[attempts++];
    }
    boolean accept(long next) {
        if(next<=sequence || ended)return false;
        sequence=next;
        return true;
    }
}
