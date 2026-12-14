// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

/** Pure retry policy. All callers run on the service main looper. Monotonic times only. */
final class LivePlan {
    enum Step { NONE, OPEN, WAIT_NETWORK, RETRY }
    static final long[] DELAYS = {3000,10000,30000,60000};
    private boolean wanted, offline, retry;
    private int count, tries;
    int index;
    private long due, lastAdvance, playingSince, lastPosition;
    private boolean advanced;
    void start(int sources) {
        count=sources; tries=0; index=0;
        wanted=true; offline=true; retry=false;
    }
    void stop(){ wanted=false; }
    boolean active(){ return wanted; }
    boolean waiting(){ return offline || retry; }
    Step fail(long now) {
        if (!wanted || waiting()) return Step.NONE;
        retry=true;
        due=now+DELAYS[tries];
        tries=Math.min(tries+1,DELAYS.length-1);
        return Step.RETRY;
    }
    Step tick(long now, boolean connected, boolean changed, boolean running, long position, boolean suspended) {
        if (!wanted) return Step.NONE;
        if (!connected) {
            if (offline) return Step.NONE;
            offline=true; retry=false;
            return Step.WAIT_NETWORK;
        }
        if (offline || (retry && (now>=due || changed)) || (changed && !running && !suspended)) {
            if (retry && !changed) index=(index+1)%count;
            offline=false;retry=false;advanced=false;
            lastAdvance=now;lastPosition=-1;playingSince=-1;
            return Step.OPEN;
        }
        if (retry) return Step.NONE;
        if (suspended) { lastAdvance=now; playingSince=-1; return Step.NONE; }
        if (running && position!=lastPosition) {
            if (playingSince<0) playingSince=now;
            if (now-playingSince>=12000) tries=0;
            lastAdvance=now;lastPosition=position;advanced=true;
        } else {
            playingSince=-1;
            if (now-lastAdvance >= (advanced?10000:22000)) return fail(now);
        }
        return Step.NONE;
    }
}
