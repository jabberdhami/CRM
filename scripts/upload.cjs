const fs=require('node:fs');
async function main(){
 const config=JSON.parse(fs.readFileSync('.local/upload.json','utf8'));
 const files=process.argv.slice(2).length?process.argv.slice(2):['.htaccess','index.html','assets/style.css','assets/app.js','api.php','schema.sql','config.php'];
 for(const f of files){
  const bytes=fs.readFileSync(f),url=config.url.replace(/\/$/,'')+'/'+f+'?override=true';
  const headers={'X-Auth':config.auth_key,'X-Auth-Rest':config.rest_auth_key,'Tus-Resumable':'1.0.0','Upload-Offset':'0'};
  const start=await fetch(url,{method:'POST',headers:{...headers,'Upload-Length':String(bytes.length)}});
  if(start.status!==201)throw new Error(f+': initialization '+start.status+' '+(await start.text()).slice(0,150));
  const end=await fetch(url,{method:'PATCH',headers:{...headers,'Content-Type':'application/offset+octet-stream'},body:bytes});
  if(end.status!==204||Number(end.headers.get('Upload-Offset'))!==bytes.length)throw new Error(f+': incomplete '+end.status);
  console.log(f+': uploaded '+bytes.length+' bytes');
 }
}
main().catch(e=>{console.error(e.message,e.cause?.code||'');process.exitCode=1});
