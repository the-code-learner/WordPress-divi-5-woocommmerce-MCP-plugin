'use strict';
// A REAL Node/V8 Uint8Array is attached to one remapped 64 KiB native VMA.
// Explicitly detaching stale buffers is required. No transparent heap paging.
const assert = require('node:assert/strict');
const pager = require(process.argv[2] || './chromium-v8-disk-window-addon.node');
const logicalGiB = Number(process.argv[3] || 32);
assert([1, 8, 32].includes(logicalGiB));
const GIB = 1073741824n;
const WINDOW = 65536n;
const SIZE = BigInt(logicalGiB) * GIB;

pager.open(logicalGiB);
assert.throws(() => pager.open(logicalGiB), /already open/);
const slots = [0n, 524288n, (3n * GIB / 4n) & ~(WINDOW - 1n),
               (SIZE / 2n) & ~(WINDOW - 1n), SIZE - WINDOW];
let previous = null;
for (let i = 0; i < slots.length; i++) {
  const view = pager.view(slots[i]);
  if (previous !== null) {
    assert.equal(previous.byteLength, 0, 'old V8 TypedArray must be detached');
    assert.equal(previous[17], undefined, 'old JS view must not alias new data');
  }
  assert.equal(view.byteLength, Number(WINDOW));
  view[17] = 90 + i;
  previous = view;
}
for (let i = 0; i < slots.length; i++) {
  const view = pager.view(slots[i]);
  if (previous !== null) assert.equal(previous.byteLength, 0);
  assert.equal(view[17], 90 + i, `persistent byte at ${slots[i]} must match`);
  previous = view;
}
assert.throws(() => pager.view(1n), /Invalid logical window offset/);
assert.throws(() => pager.view(SIZE), /Invalid logical window offset/);
assert.equal(previous.byteLength, Number(WINDOW),
             'invalid map request should NOT invalidate active view');
if (logicalGiB >= 8) {
  assert.equal(pager.directReservationFails(), true,
    'normal anonymous mmap must fail under strict RLIMIT_AS');
}
// Exercise repeated remaps under real V8; this measures overhead, not a
// benchmark for Chromium's heap or a production throughput guarantee.
if (logicalGiB === 32) {
  const count = 2000;
  let recycledView = previous;
  const started = process.hrtime.bigint();
  for (let i = 0; i < count; i++) {
    const view = pager.view(slots[i % slots.length]);
    if (recycledView !== null) assert.equal(recycledView.byteLength, 0);
    view[31] = i & 255;
    recycledView = view;
  }
  previous = recycledView;
  const millis = Number(process.hrtime.bigint() - started) / 1e6;
  console.log(`v8_window_stress=passed rounds=${count} elapsed_ms=${millis.toFixed(1)} windows_per_second=${Math.round(count * 1000 / millis)}`);
}
const stats = pager.stats();
assert.equal(stats.logicalGiB, logicalGiB);
assert.equal(stats.windowKiB, 64);
assert(stats.diskBlocksKiB < 10240, 'backing must stay sparse');
pager.close();
assert.equal(previous.byteLength, 0, 'close detaches remaining view');
console.log(`v8_actual_typed_arrays=passed logical_gib=${stats.logicalGiB} window_kib=${stats.windowKiB} vm_kib=${stats.vmKiB} disk_blocks_kib=${stats.diskBlocksKiB}`);
