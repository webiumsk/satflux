/** BTCPay 2.5.1 rejects longer pay button texts of a Point of Sale. */
export const POS_BUTTON_TEXT_MAX_LENGTH = 30;

/**
 * Shorten a pay button text saved before the limit existed, without leaving a part
 * of the `{0}` price placeholder or half of a character behind. Keep in sync with
 * PosUpdatePayloadBuilder::limitButtonText.
 */
export function limitPosButtonText(text: string): string {
  if (text.length <= POS_BUTTON_TEXT_MAX_LENGTH) return text;
  return text
    .slice(0, POS_BUTTON_TEXT_MAX_LENGTH)
    .replace(/[\uD800-\uDBFF]$/, '')
    .replace(/\{0?$/, '')
    .trimEnd();
}
