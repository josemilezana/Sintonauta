package org.sintonauta.client;

public final class LivePlanTest {
    static int checks=0;
    static void same(Object x,Object y){if(!x.equals(y))throw new AssertionError(checks+" "+x+" != "+y);checks++;}
    public static void main(String[] args) {
        LivePlan p=new LivePlan();p.start(2);
        same(p.tick(0,false,false,false,0,false),LivePlan.Step.NONE);
        same(p.tick(1200000,true,true,false,0,false),LivePlan.Step.OPEN);
        same(p.tick(1201000,true,false,true,500,false),LivePlan.Step.NONE);
        same(p.tick(1202000,false,true,false,0,false),LivePlan.Step.WAIT_NETWORK);
        same(p.tick(1203000,false,false,false,0,false),LivePlan.Step.NONE);
        same(p.tick(1300000,true,false,false,0,false),LivePlan.Step.OPEN);
        same(p.tick(1300200,true,false,false,0,false),LivePlan.Step.NONE);
        long now=1301000;
        for(int i=0;i<30;i++){
            int wait=new int[]{3000,10000,30000,60000}[Math.min(i,3)];
            same(p.fail(now),LivePlan.Step.RETRY);
            same(p.fail(now),LivePlan.Step.NONE);
            now+=wait;
            same(p.tick(now-1,true,false,false,0,false),LivePlan.Step.NONE);
            same(p.tick(now,true,false,false,0,false),LivePlan.Step.OPEN);
            same(p.index,(i+1)%2);
        }
        for(int i=0;i<15;i++)same(p.tick(now+=1000,true,false,true,1000L*i,false),LivePlan.Step.NONE);
        same(p.tick(now+=10000,true,false,false,0,false),LivePlan.Step.RETRY);
        same(p.tick(now+=3000,true,false,false,0,false),LivePlan.Step.OPEN);
        same(p.tick(now+=22000,true,false,false,0,false),LivePlan.Step.RETRY);
        same(p.tick(++now,true,true,false,0,false),LivePlan.Step.OPEN);
        same(p.tick(now+=120000,true,false,false,0,true),LivePlan.Step.NONE);
        same(p.tick(++now,false,false,false,0,false),LivePlan.Step.WAIT_NETWORK);
        p.stop();
        same(p.tick(++now,true,true,false,0,false),LivePlan.Step.NONE);
        same(p.active(),false);
        p.start(1);
        same(p.tick(++now,true,false,false,0,false),LivePlan.Step.OPEN);
        same(p.index,0);
        same(p.tick(++now,true,true,true,500,false),LivePlan.Step.NONE);
        same(p.tick(++now,true,true,false,0,false),LivePlan.Step.OPEN);
        System.out.println("OK: "+checks+" comprobaciones del plan de radio nativo");
    }
}
