import test from 'node:test';
import assert from 'node:assert/strict';
import { toastRole } from '../../resources/js/toast-role.js';

test('toast de erro usa alert e os demais usam status', () => {
    assert.equal(toastRole('danger'), 'alert');
    for (const variant of ['success', 'warning', 'info', '', undefined]) {
        assert.equal(toastRole(variant), 'status');
    }
});
