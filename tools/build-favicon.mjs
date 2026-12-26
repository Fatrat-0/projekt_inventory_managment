// Reproduce both static favicon files from the existing Blade vector; no screenshots or external service.
import {readFile, writeFile} from 'node:fs/promises';
import {chromium} from '@playwright/test';
const source = await readFile(new URL('../resources/views/components/application-logo.blade.php', import.meta.url), 'utf8');
const svg = source.replace('{{ $attributes }}', '').replace('aria-hidden="true"', 'width="40" height="40"').trim() + '\n';
if (svg.includes('{{') || !svg.includes('<svg') || /<script|https?:\/\/(?!www.w3.org\/2000\/svg)/.test(svg)) throw new Error('Invalid local logo source');
const browser = await chromium.launch({channel:'chrome',headless:true});
let frames;
try {
 const page = await browser.newPage();
 frames = await page.evaluate(async svg => {
  const image = new Image(); image.src = 'data:image/svg+xml;charset=utf-8,'+encodeURIComponent(svg); await image.decode();
  return [16,32].map(size => {const canvas=document.createElement('canvas');canvas.width=canvas.height=size;const context=canvas.getContext('2d');context.drawImage(image,0,0,size,size);return {size,rgba:Array.from(context.getImageData(0,0,size,size).data)};});
 },svg);
} finally { await browser.close(); }
// Uncompressed 32-bit DIB frames also support ICO readers without PNG-in-ICO support.
const entries=[], images=[];let offset=6+16*frames.length;
for (const {size,rgba} of frames) {
 const maskStride=Math.ceil(size/32)*4, dib=Buffer.alloc(40+size*size*4+maskStride*size);
 dib.writeUInt32LE(40,0);dib.writeInt32LE(size,4);dib.writeInt32LE(size*2,8);dib.writeUInt16LE(1,12);dib.writeUInt16LE(32,14);dib.writeUInt32LE(size*size*4,20);
 for(let y=0;y<size;y++)for(let x=0;x<size;x++) {
  const from=(y*size+x)*4,to=40+((size-1-y)*size+x)*4;
  dib[to]=rgba[from+2];dib[to+1]=rgba[from+1];dib[to+2]=rgba[from];dib[to+3]=rgba[from+3];
  if(!rgba[from+3])dib[40+size*size*4+(size-1-y)*maskStride+(x>>3)]|=0x80>>(x%8);
 }
 const entry=Buffer.alloc(16);entry[0]=entry[1]=size;entry.writeUInt16LE(1,4);entry.writeUInt16LE(32,6);entry.writeUInt32LE(dib.length,8);entry.writeUInt32LE(offset,12);offset+=dib.length;entries.push(entry);images.push(dib);
}
const header=Buffer.alloc(6);header.writeUInt16LE(1,2);header.writeUInt16LE(frames.length,4);
await writeFile(new URL('../public/favicon.svg',import.meta.url),svg);
await writeFile(new URL('../public/favicon.ico',import.meta.url),Buffer.concat([header,...entries,...images]));
console.log('favicon.svg + favicon.ico (16×16, 32×32): existing application vector');
