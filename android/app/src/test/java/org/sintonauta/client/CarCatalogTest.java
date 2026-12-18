// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;
import org.junit.Test;
import org.json.*;
import static org.junit.Assert.*;

public class CarCatalogTest {
    private static final String E="aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa";
    private static final String L="bbbbbbbbbbbbbbbbbbbbbbbb";
    @Test public void selectionUsesOnlyValidatedIdentifiers() {
        assertEquals("op=select&station=rne1",CarCatalog.queryFor("car-station:rne1",false));
        String id="car-episode:pi-"+E+":"+E+":1:"+L;
        assertEquals("op=select&show=pi-"+E+"&episode="+E+"&page=1&list="+L,CarCatalog.queryFor(id,false));
        assertTrue(CarCatalog.queryFor(id,true).endsWith("&next=1"));
        assertNull(CarCatalog.queryFor("car-station:rne1&op=sync",false));
        assertNull(CarCatalog.queryFor("car-episode:show:"+E+":5001:",false));
        assertNull(CarCatalog.queryFor("car-episode:show:"+E+":1:",true));
        assertNull(CarCatalog.queryFor("https://example.com/audio",false));
    }
    @Test public void remoteControlStepsValidateMediaIds() {
        assertEquals("op=select&station=rne1&step=prev",CarCatalog.stepQuery("car-station:rne1",false));
        assertNull(CarCatalog.stepQuery("car-station:rne1&step=next",true));
        String id="car-episode:pi-"+E+":"+E+":1:"+L;
        assertTrue(CarCatalog.stepQuery(id,false).endsWith("&step=prev"));
        assertNull(CarCatalog.stepQuery("car-episode:show:"+E+":1:",true));
    }
    @Test public void retryPolicyIsBounded() {
        assertEquals(3000,CarRetryPolicy.delay(1));
        assertEquals(10000,CarRetryPolicy.delay(2));
        assertEquals(90000,CarRetryPolicy.delay(1000));
        assertFalse(CarRetryPolicy.expired(1799999,0));
        assertTrue(CarRetryPolicy.expired(1800000,0));
        assertEquals(12,CarRetryPolicy.MAX_CLOSED);
    }
    @Test public void podcastIdentityAndResumeAreSourceScoped() throws Exception {
        JSONObject row=new JSONObject().put("id",E).put("show","pi-"+E).put("title","Episode")
            .put("name","Show").put("url","https://publisher.example/track.mp3").put("position",123)
            .put("list",L).put("queue",true);
        CarCatalog.Item item=new CarCatalog.Item(row);
        assertTrue(item.episode());assertTrue(item.playable());assertTrue(item.queue);
        assertEquals(123,item.position);assertEquals("car-episode:pi-"+E+":"+E+":1:"+L,item.mediaId());
    }
    @Test public void hoursAreAssignedOnlyForUnambiguousIntervals() {
        assertEquals(2,CarSync.hour(7200000,7210000,10000));
        assertEquals(-1,CarSync.hour(7199000,7201000,2000));
        assertEquals(-1,CarSync.hour(7200000,7201000,10000));
        assertEquals(-1,CarSync.hour(7200000,7330000,1000));
    }
    @Test public void httpsAndBounds() throws Exception {
        assertTrue(CarCatalog.safeHttps("https://dts.podtrac.com/redirect.mp3/archive.org/foo.mp3"));
        for(String url:new String[]{"http://radio.example/a","https://127.0.0.1/a","https://secret"+"@radio.example/a","https://host.local/a","https://host.example/a#secret"})
            assertFalse(url,CarCatalog.safeHttps(url));
        JSONArray a=new JSONArray();for(int i=0;i<26;i++)a.put(new JSONObject().put("id","id"+i).put("title","Name"));
        try{new CarCatalog.Page(new JSONObject().put("items",a));fail("Oversized catalogue page");}
        catch(JSONException expected){}
    }
}
