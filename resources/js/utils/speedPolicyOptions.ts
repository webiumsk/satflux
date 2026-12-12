/**
 * On-chain confirmation policies of a BTCPay store, fastest first.
 *
 * `HighSpeed` settled on unconfirmed payments until BTCPay 2.5.0, which now
 * treats it as `MediumSpeed`. It is offered only while a store still has it,
 * so the form shows the stored value without letting anyone newly pick it.
 */
export const LEGACY_ZERO_CONFIRMATION_POLICY = 'HighSpeed';
export const DEFAULT_SPEED_POLICY = 'MediumSpeed';

const POLICY_LABEL_KEYS: ReadonlyArray<readonly [value: string, labelKey: string]> = [
  ['MediumSpeed', 'stores.settings_speed_policy_medium'],
  ['LowMediumSpeed', 'stores.settings_speed_policy_low_medium'],
  ['LowSpeed', 'stores.settings_speed_policy_low'],
];

export function speedPolicyOptions(
  t: (key: string) => string,
  storedPolicy: string | null | undefined,
): { label: string; value: string }[] {
  const options = POLICY_LABEL_KEYS.map(([value, labelKey]) => ({ label: t(labelKey), value }));
  if (storedPolicy === LEGACY_ZERO_CONFIRMATION_POLICY) {
    options.unshift({
      label: t('stores.settings_speed_policy_high_legacy'),
      value: LEGACY_ZERO_CONFIRMATION_POLICY,
    });
  }

  return options;
}
