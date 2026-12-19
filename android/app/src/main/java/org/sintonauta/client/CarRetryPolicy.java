// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

/** Bounded, process-local retry policy; no credentials or history on disk. */
final class CarRetryPolicy {
    static final long TTL=30*60*1000L;
    static final int MAX_CLOSED=12;
    static long delay(int failures){
        switch(Math.max(1,failures)){
            case 1:return 3000;
            case 2:return 10000;
            case 3:return 30000;
            case 4:return 60000;
            default:return 90000;
        }
    }
    static boolean expired(long now,long at){return now>=at&&now-at>=TTL;}
}
