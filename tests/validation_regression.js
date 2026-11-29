const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const handlers = new Map();
vm.runInNewContext(fs.readFileSync(require.resolve('../js/validation.js'),'utf8'), {
    document:{addEventListener(name,handler){handlers.set(name,handler);}}
});
function field(validity, properties={}) {
    return {validity,dataset:{},message:'',setCustomValidity(message){this.message=message;},...properties};
}
const required=field({valueMissing:true});
handlers.get('invalid')({target:required});
assert.equal(required.message,'Please complete this field.');
handlers.get('input')({target:required});
assert.equal(required.message,'');
assert.equal(required.dataset.englishValidation,undefined);
const email=field({typeMismatch:true},{type:'email'});
handlers.get('invalid')({target:email});
assert.equal(email.message,'Please enter a valid email address.');
const number=field({rangeUnderflow:true},{min:'1'});
handlers.get('invalid')({target:number});
assert.equal(number.message,'Please enter a value of at least 1.');
const image=field({customError:true},{message:'Images must not exceed 5 MB.'});
handlers.get('invalid')({target:image});
handlers.get('change')({target:image});
assert.equal(image.message,'Images must not exceed 5 MB.');
console.log('PASS: English required, email, range, feedback reset, and custom image validation.');
