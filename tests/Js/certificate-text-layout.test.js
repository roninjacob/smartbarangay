import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { baseline, clean, fitText, lineOffset, mmToPoints, pointsToMm } from '../../resources/js/certificate-text-layout.js';

// The same fixture is checked against App\Support\CertificateTextLayout in CertificateTypographyTest.
const fixture = JSON.parse(readFileSync(new URL('../Fixtures/certificate-text-layout.json', import.meta.url), 'utf8'));
const typography = { line_height: 1.2, min_size: 4, max_size: 72, shrink_step: 0.25, mm_per_point: 25.4 / 72 };
const measure = (text, size) => Array.from(text).length * size * 0.5;

for (const item of fixture.cases) {
    test(`fits like the PDF renderer: ${item.name}`, () => {
        const result = fitText({ ...item, text: clean(item.text) }, measure, typography);
        assert.deepEqual(result, item.expected);
    });
}

test('line offsets and baselines match the PDF renderer', () => {
    for (const item of fixture.offsets) assert.equal(lineOffset(item.line, item.box, item.alignment), item.expected);
    for (const item of fixture.baselines) assert.equal(baseline(item.top, item.size, item.index, typography), item.expected);
});

test('millimetres and points convert both ways', () => {
    assert.equal(pointsToMm(72, typography), 25.4);
    assert.equal(mmToPoints(25.4, typography), 72);
    assert.equal(pointsToMm(mmToPoints(12.5, typography), typography), 12.5);
});
