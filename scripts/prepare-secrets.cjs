const fs=require('node:fs');
const crypto=require('node:crypto');
fs.mkdirSync('.local',{recursive:true});
const path='.local/private.json';
const p=fs.existsSync(path)?JSON.parse(fs.readFileSync(path,'utf8')):{dbPassword:crypto.randomBytes(24).toString('base64url')+'Aa1',setupKey:crypto.randomBytes(32).toString('hex'),adminPassword:crypto.randomBytes(18).toString('base64url')+'aA1!'};
fs.writeFileSync(path,JSON.stringify(p));
const php=JSON.stringify;
fs.writeFileSync('config.php',`<?php\nreturn ['db_host'=>'127.0.0.1','db_name'=>'u158527793_devkalacrm','db_user'=>'u158527793_crmuser','db_password'=>${php(p.dbPassword)},'setup_key'=>${php(p.setupKey)}];\n`);
process.stdout.write(JSON.stringify(p));
