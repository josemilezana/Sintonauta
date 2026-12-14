package org.sintonauta.client;

public final class EpisodePlanTest {
    static int checks=0;
    static void same(long x,long y){if(x!=y)throw new AssertionError(checks+" "+x+" != "+y);checks++;}
    static void yes(boolean value){same(value?1:0,1);}
    public static void main(String[] args) {
        EpisodePlan p=new EpisodePlan();
        p.position(123450,-1);
        same(p.at,123450); same(p.duration,-1);same(p.bound(-20),0);
        p.position(123450,7200000);
        same(p.bound(7300000),7200000);
        p.sleep(123,900000);yes(!p.expired(900122));yes(p.expired(900123));
        p.sleep(500,0);yes(!p.expired(999999));
        same(p.retry(),1500);same(p.retry(),5000);same(p.retry(),15000);same(p.retry(),0);
        same(p.at,123450);
        p.attempts=0;p.pause(1000);same(p.retry(),0);yes(p.paused);same(p.idleUntil,301000);
        p.resume();yes(!p.paused);same(p.idleUntil,0);
        yes(p.accept(1));yes(!p.accept(1));yes(p.accept(3));yes(!p.accept(2));
        p.position(7300000,7200000);same(p.at,7200000);
        p.end(30000);yes(!p.accept(4));yes(p.canAdvance(59999));yes(!p.canAdvance(60000));same(p.retry(),0);
        p.sleep(30000,5000);yes(!p.canAdvance(35000));
        System.out.println("OK: "+checks+" comprobaciones de episodios");
    }
}
