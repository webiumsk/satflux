import { describe, expect, it } from 'vitest';
import { limitPosButtonText } from '../utils/posButtonText';

describe('Point of Sale pay button text limit', () => {
  // Same cases as PosUpdatePayloadBuilderTest::buttonTexts.
  it.each([
    ['empty', '', ''],
    ['default', 'Buy for {0}', 'Buy for {0}'],
    ['at the limit', 'á'.repeat(30), 'á'.repeat(30)],
    ['over the limit', 'á'.repeat(31), 'á'.repeat(30)],
    ['cut inside the placeholder', 'Zaplatiť bitcoinom teraz za {0} hneď', 'Zaplatiť bitcoinom teraz za'],
    ['emoji across the limit', 'a'.repeat(29) + '🎉 pay', 'a'.repeat(29)],
  ])('%s', (_name, text, expected) => {
    expect(limitPosButtonText(text)).toBe(expected);
  });
});
