import assert from 'node:assert/strict';
import test from 'node:test';
import { cleanText, nameCase, phoneValue, fieldProblem } from '../../resources/js/resident-inputs.js';

test('name casing handles pasted text and preserves intentional capitals and initials', () => {
    assert.equal(nameCase('  rOnIn\u00a0 JaCoB '), 'Ronin Jacob');
    assert.equal(nameCase('maría ana de la cruz'), 'María Ana de la Cruz');
    assert.equal(nameCase("O'Neill-McKay DeLeon AJ III"), "O'Neill-McKay DeLeon AJ III");
    assert.equal(nameCase('d’angelo niña-reyes'), 'D’Angelo Niña-Reyes');
    assert.equal(nameCase('ÑIGO'), 'Ñigo');
});

test('name validation accepts combining accents and rejects digits and empty required names', () => {
    const issue = value => fieldProblem({ name: 'first_name', value, required: true });
    assert.equal(issue('Jose\u0301'), '');
    assert.equal(issue("O'Neill-Santos"), '');
    assert.ok(issue('Ronin123'));
    assert.ok(issue('   '));
    assert.equal(fieldProblem({ name: 'middle_name', value: '' }), '');
});

test('mobile formats normalize while local landlines retain their area codes', () => {
    for (const number of ['09171234567', '+63 917 123 4567', '0917-123-4567']) {
        assert.equal(phoneValue(number), '09171234567');
        assert.equal(fieldProblem({ name: 'contact_number', value: number }), '');
    }
    for (const number of ['(043) 123-4567', '(02) 8123-4567', '8123-4567']) {
        assert.equal(phoneValue(number), number);
        assert.equal(fieldProblem({ name: 'emergency_contact_number', value: number }), '');
    }
    for (const number of ['0917123456', '+63917123456', '00000000000', '0917-abc-4567']) {
        assert.ok(fieldProblem({ name: 'contact_number', value: number }));
    }
});

test('birthdates use the rendered Philippine cutoff, not the browser timezone', () => {
    const date = { name: 'birthdate', max: '2026-12-19' };
    assert.ok(fieldProblem({ ...date, value: '2026-12-20' }));
    assert.equal(fieldProblem({ ...date, value: date.max }), '');
});

test('free text cleanup preserves document acronyms, punctuation and numbers', () => {
    assert.equal(cleanText('  DSWD\t   4Ps  #001  '), 'DSWD 4Ps #001');
});
