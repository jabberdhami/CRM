const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('assets/app.js', 'utf8');
function extract(name, end) {
  return source.slice(source.indexOf('function '+name), source.indexOf(end, source.indexOf('function '+name)));
}
const context = {S:{fields:[{id:2}]}};
vm.createContext(context);
vm.runInContext(extract('parseCSV', '\nconst csvColumns'), context);
test('CSV handles quoted commas, escaped quotes, CRLF and multiline notes',()=>{
  const rows = context.parseCSV('name,notes\r\n"Alpha, Inc","Said ""hello""\nCall Friday"\r\n');
  assert.equal(rows[0].name,'Alpha, Inc');
  assert.equal(rows[0].notes,'Said "hello"\nCall Friday');
});
test('CSV maps custom fields and handles BOM',()=>{
  const rows=context.parseCSV('\uFEFFname,custom_2\nExample,Referral');
  assert.equal(rows[0].custom_values[2],'Referral');
});
test('CSV rejects malformed and ambiguous files',()=>{
  for(const csv of ['email\na@b.com','name,name\na,b','name,notes\na','name\n"oops','name'])assert.throws(()=>context.parseCSV(csv));
});
test('All UI action names are handled',()=>{
  const actions=[...source.matchAll(/data-action="([a-z-]+)"/g)].map(m=>m[1]);
  for(const action of new Set(actions))assert.ok(source.includes("case'"+action+"':"),action);
});
test('Company branding uses defaults and escapes names and logo attributes',()=>{
  const ctx=vm.createContext({});
  vm.runInContext(source.slice(0,source.indexOf('function toast')),ctx);
  assert.match(vm.runInContext('brand()',ctx),/DevKala/);
  vm.runInContext('S.branding={company_name:"<Acme & Co>",logo:"data:image/png;base64,abc"}',ctx);
  const html=vm.runInContext('brand()',ctx);
  assert.match(html,/&lt;Acme &amp; Co&gt;/);
  assert.match(html,/class="brand-logo"/);
  assert.ok(!html.includes('<Acme'));
  vm.runInContext('S.branding.logo=""',ctx);
  assert.match(vm.runInContext('brand()',ctx),/class="brand-mark"/);
});
test('Company settings are editable only by administrators',()=>{
  const ctx=vm.createContext({});
  vm.runInContext(source.slice(0,source.indexOf('function toast')),ctx);
  vm.runInContext(extract('brandingSettings','\nasync function readCompanyLogo'),ctx);
  vm.runInContext("S.user={role:'member'}",ctx);
  assert.ok(!vm.runInContext('brandingSettings()',ctx).includes('id="company-logo"'));
  vm.runInContext("S.user={role:'admin'};var field=()=>'<input name=\"company_name\">'",ctx);
  assert.match(vm.runInContext('brandingSettings()',ctx),/id="company-logo"/);
});
