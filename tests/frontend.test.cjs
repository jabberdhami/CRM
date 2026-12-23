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
