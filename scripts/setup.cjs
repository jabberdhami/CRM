const fs=require('node:fs');
const base='https://crm.devkala.com/api.php?action=';
async function main(){
 const p=JSON.parse(fs.readFileSync('.local/private.json','utf8'));
 const email=process.argv[2]||'admin@devkala.com';
 const session=await fetch(base+'session');const cookie=session.headers.getSetCookie().map(x=>x.split(';')[0]).join('; ');const {csrf}=await session.json();
 const response=await fetch(base+'setup',{method:'POST',headers:{'Content-Type':'application/json','Cookie':cookie,'X-CSRF-Token':csrf},body:JSON.stringify({key:p.setupKey,name:'DevKala Admin',email,password:p.adminPassword})});
 const result=await response.json();if(!response.ok)throw new Error(result.error);
 p.adminEmail=email;fs.writeFileSync('.local/private.json',JSON.stringify(p));
 fs.writeFileSync('.local/CRM-login.txt',`DevKala CRM\nhttps://crm.devkala.com\n\nEmail: ${email}\nTemporary password: ${p.adminPassword}\n\nChange this password in Settings after your first sign-in.\nThis file is private and excluded from GitHub.\n`);
 console.log('Administrator created. Credentials saved to .local/CRM-login.txt.');
}
main().catch(e=>{console.error(e.message,e.cause?.code||'');process.exitCode=1});
