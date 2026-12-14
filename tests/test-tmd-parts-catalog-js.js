'use strict';
const assert = require('node:assert/strict');
const { applyExpiry, conservativeNow } = require('../wp-content/themes/blocksy-child/assets/js/tmd-parts-catalog.js');
function content(until, promoOnly, deadlines) {
  const badges = deadlines.map(deadline => ({hidden:false, dataset:{partsPromotionUntil:String(deadline)}}));
  return {hidden:false, dataset:{partsExpiresAt:String(until),partsPromoOnly:promoOnly?'1':'0'}, badges,
    querySelectorAll(){return badges;}};
}
const status = {hidden:true};
const regular = content(3000,false,[2000,2800]);
assert.equal(applyExpiry(regular,status,1000),2000);
assert.equal(applyExpiry(regular,status,2000),2800);
assert.equal(regular.badges[0].hidden,true);
assert.equal(regular.badges[1].hidden,false);
assert.equal(regular.hidden,false);
assert.equal(applyExpiry(regular,status,3000),null);
assert.equal(regular.hidden,true);
assert.equal(status.hidden,false);
const promotion = content(3000,true,[2000]);
assert.equal(applyExpiry(promotion,{hidden:true},2000),null);
assert.equal(promotion.hidden,true,'Expired promotion filter must not present an obsolete result count');
const restored=content(3000,false,[2800]);
assert.equal(applyExpiry(restored,{hidden:true},1000,true),null);
assert.equal(restored.hidden,true,'A BFCache restore cannot reveal a previously withdrawn item');
const malformed=content(NaN,false,[]);
assert.equal(applyExpiry(malformed,{hidden:true},1000),null);
assert.equal(malformed.hidden,true);
assert.equal(conservativeNow(1000, 2000, 250),2250,'A slow client clock cannot prolong freshness');
assert.equal(conservativeNow(3000, 2000, 250),3000,'A fast client clock expires conservatively');
console.log('OK: expiry, filter invalidation, BFCache and malformed freshness');
