import { Page, expect } from '@playwright/test';
import { AxeBuilder } from '@axe-core/playwright';

/** Brak naruszeń WCAG 2.2 AA o wadze „serious” lub „critical” na bieżącej stronie. */
export async function expectAccessible(page: Page) {
  const r = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).exclude('iframe').analyze();
  const bad = r.violations.filter((v) => v.impact === 'serious' || v.impact === 'critical');
  expect(bad.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
}
