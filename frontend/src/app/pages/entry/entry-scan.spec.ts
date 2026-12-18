import { TestBed } from '@angular/core/testing';
import { EntryScan } from './entry-scan';
import { EntryResult, EntryService } from '../../services/entry.service';
import { testProviders } from '../../testing/test-providers';

const screening = { id: 17, movieTitle: 'Lis', hall: { id: 2, name: 'Sala 2' }, startsAt: '2026-12-18T19:00:00Z', endsAt: '2026-12-18T20:32:00Z' };
const seat = { rowLabel: 'F', seatNumber: 8, zoneCode: 'vip', zoneLabel: 'VIP' };

function setup(verify: (code: string) => EntryResult) {
  const calls: string[] = [];
  TestBed.configureTestingModule({
    providers: [
      ...testProviders,
      {
        provide: EntryService,
        useValue: {
          todayScreenings: async () => [screening],
          verify: async (_id: number, code: string) => (calls.push('verify:' + code), verify(code)),
          admit: async (_id: number, code: string) => (calls.push('admit:' + code), { result: 'valid', label: 'Ważny – wpuść na salę', seat }),
        },
      },
    ],
  });
  const fixture = TestBed.createComponent(EntryScan);
  fixture.componentRef.setInput('id', '17');
  return { scan: fixture.componentInstance, calls };
}

describe('EntryScan', () => {
  it('najpierw sprawdza, a wpuszcza dopiero po decyzji i tym samym kodem', async () => {
    const { scan, calls } = setup(() => ({ result: 'valid', label: 'Ważny – wpuść na salę', seat }));
    await scan.ngOnInit();
    await scan.check('CPTK1.TK-AAA');
    expect(scan.step()).toBe('verified');
    // kolejny skan nie nadpisuje ważnego biletu, który czeka na „Wpuść”
    await scan.check('CPTK1.TK-BBB');
    await scan.admit();
    expect(calls).toEqual(['verify:CPTK1.TK-AAA', 'admit:CPTK1.TK-AAA']);
    expect(scan.step()).toBe('admitted');
  });

  it('po nieważnym bilecie od razu przyjmuje następny skan, a wpuścić się nie da', async () => {
    const { scan, calls } = setup((code) => (code === 'zly' ? { result: 'invalid', label: 'Nieważny lub na inny seans' } : { result: 'used', label: 'Już wykorzystany', seat, scannedAt: '2026-12-18T15:39:34Z' }));
    await scan.ngOnInit();
    await scan.check('zly');
    await scan.admit();
    await scan.check('drugi');
    expect(calls).toEqual(['verify:zly', 'verify:drugi']);
    expect(scan.result()?.result).toBe('used');
  });
});
