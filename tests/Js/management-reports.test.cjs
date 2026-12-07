const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const context = { window: {}, module: { exports: {} }, AbortController };
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/itflow/management-reports.js'), 'utf8'), context);
const { pct, human, scalar } = context.module.exports;

test('percent presentation preserves unavailable values rather than inventing zero', () => {
    for (const value of [null, undefined, NaN, Infinity, '90', {}]) assert.equal(pct(value), 'N/A');
    assert.equal(pct(0), '0.0%');
    assert.equal(pct(89.96), '90.0%');
});

test('labels are formatted as plain text without interpreting markup', () => {
    assert.equal(human('not_assessed'), 'Not Assessed');
    assert.equal(scalar('<img src=x onerror=alert(1)>'), '<img src=x onerror=alert(1)>');
    assert.equal(scalar({ unsafe: 'nested' }), 'N/A');
    assert.equal(scalar(false), 'No');
});

test('public initialization hooks exist without requiring page globals', () => {
    assert.equal(typeof context.window.initManagementReports, 'function');
    assert.equal(context.window.initManagementReports, context.window.showManagementReports);
});
