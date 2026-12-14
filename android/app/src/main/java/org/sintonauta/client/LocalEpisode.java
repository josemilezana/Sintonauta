// SPDX-License-Identifier: AGPL-3.0-only
package org.sintonauta.client;

import android.net.Uri;
import androidx.media3.common.C;
import androidx.media3.datasource.*;
import java.io.*;
import java.util.concurrent.*;

/** Read the selected IndexedDB blob in bounded ranges. No network or filesystem fallback. */
final class LocalEpisode extends BaseDataSource {
    interface Reader {
        CompletableFuture<byte[]> request(long offset,int count);
    }
    static final Uri SOURCE=Uri.parse("sintonauta://local/episode");
    private final long size;
    private final Reader reader;
    private long offset,remaining;
    private boolean opened;
    private byte[] block;
    private int index;
    LocalEpisode(long size, Reader reader){super(false);this.size=size;this.reader=reader;}
    @Override public long open(DataSpec spec) throws IOException {
        transferInitializing(spec);
        if(!SOURCE.equals(spec.uri)||spec.position<0||spec.position>size)throw new IOException("Rango inválido");
        remaining=size-(offset=spec.position);
        if(spec.length!=C.LENGTH_UNSET)remaining=Math.min(remaining,spec.length);
        block=null;opened=true;transferStarted(spec);
        return remaining;
    }
    @Override public Uri getUri(){return opened?SOURCE:null;}
    @Override public int read(byte[] b,int off,int len) throws IOException{
        if(len==0)return 0;
        if(remaining==0)return C.RESULT_END_OF_INPUT;
        if(block==null || index==block.length){
            int count=(int)Math.min(EpisodePlan.CHUNK,remaining);
            try {
                block=reader.request(offset,count).get(15,TimeUnit.SECONDS);
            } catch(InterruptedException e){Thread.currentThread().interrupt();throw new InterruptedIOException();}
            catch(ExecutionException|TimeoutException|CancellationException e){throw new IOException("Lectura local interrumpida",e);}
            if(block==null || block.length!=count)throw new EOFException();
            index=0;
        }
        int n=Math.min(block.length-index,len);
        System.arraycopy(block,index,b,off,n);
        index+=n;offset+=n;remaining-=n;bytesTransferred(n);return n;
    }
    @Override public void close(){block=null;if(opened){opened=false;transferEnded();}}
}
