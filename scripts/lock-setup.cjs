const fs=require('node:fs');
const p=JSON.parse(fs.readFileSync('.local/private.json','utf8'));
if(typeof p.dbPassword!=='string'||p.dbPassword.length<20)throw new Error('Missing database credential');
fs.writeFileSync('config.php',`<?php\nreturn ['db_host'=>'127.0.0.1','db_name'=>'u158527793_devkalacrm','db_user'=>'u158527793_crmuser','db_password'=>${JSON.stringify(p.dbPassword)},'setup_key'=>''];\n`);
console.log('One-time setup disabled in local deployment configuration.');
