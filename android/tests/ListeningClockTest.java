package org.sintonauta.client;
public class ListeningClockTest {
  static void eq(long a,long b){if(a!=b)throw new AssertionError(a+" != "+b);}
  public static void main(String[] args){
    ListeningClock c=new ListeningClock();
    eq(c.sample(1000,false),0);eq(c.sample(2000,true),0);eq(c.sample(62000,true),60000);
    eq(c.sample(92000,false),90000);eq(c.sample(192000,false),90000);
    eq(c.sample(200000,true),90000);eq(c.sample(320000,false),210000);eq(c.sample(320000,false),210000);
    System.out.println("PASS native clock: background interval, buffering/pause, resume, duplicate sample");
  }
}
