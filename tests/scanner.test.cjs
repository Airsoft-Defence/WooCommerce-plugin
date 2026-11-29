const assert = require('node:assert/strict');
const { test } = require('node:test');
const { parseMemberQr } = require('../airsoft-defence-for-woocommerce/assets/scanner.js');

const host = 'airsoft-defence.co.uk';
const member = '3ac1ada4-2614-4198-a163-01cb9cc0deb6';

test('only matching-environment member card URLs yield a UUID', () => {
    assert.equal(parseMemberQr('https://' + host + '/players/' + member, host), member);
    assert.equal(parseMemberQr(
        'https://' + host + '/players/' + member + '?checksum=' + 'a'.repeat(32), host
    ), member);
    assert.equal(parseMemberQr('https://demo.' + host + '/players/' + member, host), null);
    assert.equal(parseMemberQr('https://' + host + '/sites/checkin/' + member, host), null);
    assert.equal(parseMemberQr('https://' + host + '/players/' + member + '?token=secret', host), null);
    assert.equal(parseMemberQr('https://' + host + '.example.test/players/' + member, host), null);
    assert.equal(parseMemberQr('http://' + host + '/players/' + member, host), null);
    assert.equal(parseMemberQr('https://' + host + '/sites/../players/' + member, host), null);
    assert.equal(parseMemberQr('javascript:alert(1)', host), null);
});
