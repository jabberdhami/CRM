// Run only against this project's provisioned workspace. Creates and removes QA fixtures.
const fs=require('node:fs');
const assert=require('node:assert/strict');
const base='https://crm.devkala.com/api.php?action=';
let cookie='',csrf='',leadIds=[],taskIds=[],fieldIds=[];
async function request(action,data,expected=200,token=csrf){
 const r=await fetch(base+action,{method:data?'POST':'GET',headers:{Cookie:cookie,...(data?{'Content-Type':'application/json','X-CSRF-Token':token}:{})},body:data?JSON.stringify(data):undefined});
 const next=r.headers.getSetCookie();if(next.length)cookie=next.map(x=>x.split(';')[0]).join('; ');
 const j=await r.json();assert.equal(r.status,expected,action+': '+JSON.stringify(j));return j;
}
async function main(){
 const p=JSON.parse(fs.readFileSync('.local/private.json','utf8'));
 csrf=(await request('session')).csrf;
 await request('data',undefined,401);console.log('PASS unauthenticated access denied');
 await request('login',{email:p.adminEmail,password:p.adminPassword},403,'invalid');console.log('PASS CSRF enforced');
 const login=await request('login',{email:p.adminEmail,password:p.adminPassword});csrf=login.csrf;
 const before=await request('data');assert.equal(before.user.role,'admin');console.log('PASS administrator login and MySQL read');
 const prefix='QA '+Date.now();
 await request('save_field',{name:prefix+' priority',type:'select',options:'High,Low',required:true});
 let d=await request('data');const f=d.fields.find(f=>f.name===prefix+' priority');fieldIds.push(f.id);
 await request('save_lead',{name:prefix+' invalid'},400);console.log('PASS required custom field enforced');
 const details={name:prefix+' lead',contact:'QA Contact',email:'qa@example.com',phone:'919000000001',address:'Chandigarh, India',website:'https://example.com',requirements:'Functional test',notes:'Temporary QA record',source:'QA test',value:25000,status:'New',next_follow_up:'2026-12-24T10:00',custom_values:{[f.id]:'High'}};
 const created=await request('save_lead',details);leadIds.push(created.id);
 d=await request('data');let l=d.leads.find(l=>Number(l.id)===created.id);assert.equal(l.custom_values[f.id],'High');assert.equal(Number(l.value),25000);
 await request('save_lead',{...l,status:'Contacted'});
 await request('save_lead',{...l,status:'Lost'},409);console.log('PASS lead create/update and stale-write protection');
 await request('activity',{lead_id:l.id,kind:'call',body:'QA call completed'});
 const history=await request('detail&id='+l.id);assert.ok(history.activities.some(a=>a.body==='QA call completed'));console.log('PASS persisted activity timeline');
 await request('save_task',{title:prefix+' task',lead_id:l.id,due_at:'2026-12-24T11:00'});
 d=await request('data');const task=d.tasks.find(t=>t.title===prefix+' task');taskIds.push(task.id);await request('save_task',{...task,done:true});d=await request('data');assert.equal(Number(d.tasks.find(t=>t.id===task.id).done),1);console.log('PASS task create and completion');
 const count=d.total;
 await request('import',{rows:[{...details,name:prefix+' should not import'},{...details,name:'',email:'invalid'}]},400);
 assert.equal((await request('data')).total,count);console.log('PASS invalid import is atomic');
 await request('import',{rows:[{...details,name:prefix+' imported'}]});d=await request('data');const imported=d.leads.find(l=>l.name===prefix+' imported');assert.ok(imported);leadIds.push(imported.id);console.log('PASS CSV import backend');
 await request('save_lead',{...details,website:'javascript:alert(1)'},400);console.log('PASS unsafe website URL rejected');
 for(const file of ['config.php','schema.sql','.git/config','.local/private.json']){const r=await fetch('https://crm.devkala.com/'+file);assert.ok([403,404].includes(r.status),file+' must not be public');}console.log('PASS private files denied');
 await cleanup();
 const after=await request('data');assert.equal(after.total,before.total);assert.equal(after.tasks.length,before.tasks.length);assert.equal(after.fields.length,before.fields.length);console.log('PASS QA fixtures removed');
 await request('logout',{});await request('data',undefined,401);console.log('PASS logout revokes session');
}
async function cleanup(){for(const id of taskIds)await request('delete_task',{id});taskIds=[];for(const id of leadIds)await request('delete_lead',{id});leadIds=[];for(const id of fieldIds)await request('delete_field',{id});fieldIds=[];}
main().catch(async e=>{console.error(e.message);try{await cleanup()}catch(cleanupError){console.error('Cleanup: '+cleanupError.message)}process.exitCode=1});
