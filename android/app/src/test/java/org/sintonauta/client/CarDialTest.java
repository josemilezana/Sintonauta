// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;
import org.junit.Test;
import org.json.*;
import java.util.*;
import static org.junit.Assert.*;

public class CarDialTest {
    private JSONObject row(String id,String url) throws JSONException {
        return new JSONObject().put("id",id).put("name","Radio "+id).put("category","Generalista").put("url",url);
    }
    private List<CarDial.Station> parse(JSONObject... rows) throws Exception {
        return CarDial.parse(new JSONObject().put("stations",new JSONArray(Arrays.asList(rows))).toString());
    }
    @Test public void keepsOrderAndTracksFallback() throws Exception {
        JSONObject one=row("z","https://radio.example/a");
        one.put("alternate",new JSONObject().put("url","https://radio.example/b").put("type","hls"));
        List<CarDial.Station> items=parse(one,row("a","https://radio.example/c"),row("z","https://radio.example/d"));
        assertEquals(2,items.size());assertEquals("z",items.get(0).id);assertEquals("a",items.get(1).id);
        assertArrayEquals(new String[]{"https://radio.example/a","https://radio.example/b"},items.get(0).urls);
        assertFalse(items.get(0).hls[0]);assertTrue(items.get(0).hls[1]);
    }
    @Test public void rejectsRestrictedAndInsecure() throws Exception {
        assertTrue(parse(row("http","http://radio.example/a"),row("local","https://localhost/a"),
            row("secret","https://user"+"@radio.example/a"),row("bad/id","https://radio.example/a"),
            row("restricted","https://radio.example/a").put("policy","web"),
            row("suspended","https://radio.example/a").put("policy","suspended")).isEmpty());
    }
    @Test public void doesNotUseRestrictedAlternate() throws Exception {
        JSONObject row=row("id","https://radio.example/a").put("alternate",
            new JSONObject().put("url","https://radio.example/b").put("policy","web"));
        assertEquals(1,parse(row).get(0).urls.length);
    }
    @Test public void endpointIsExactAndHttpsOnly() throws Exception {
        assertEquals("https://server.example/radio-app/index.php?directory=state",CarDial.endpoint("https://server.example/radio-app/"));
        String[] denied={"http://server.example/","https://user"+"@server.example/","https://server.example:123/","https://server.example/a?b","https://server.example/a/#x","https://server.example/a/../"};
        for(String url:denied){
            try{CarDial.endpoint(url);fail("Invalid endpoint accepted: "+url);}
            catch(CarDial.Failure expected){assertTrue(expected.auth);}
        }
    }
    @Test public void boundsCatalogue() throws Exception {
        JSONArray rows=new JSONArray();
        for(int i=0;i<1001;i++)rows.put(row("s"+i,"https://radio.example/a"));
        try{CarDial.parse(new JSONObject().put("stations",rows).toString());fail("Limit exceeded");}
        catch(CarDial.Failure expected){assertFalse(expected.auth);}
    }
}
