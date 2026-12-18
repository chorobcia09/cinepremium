import { TestBed } from '@angular/core/testing';
import { AdvisorWidget } from './advisor-widget';
import { AdvisorError, AdvisorService, StreamHandlers } from '../../services/advisor.service';
import { testProviders } from '../../testing/test-providers';

const session = { sessionId: 'abc', expiresAt: '', notice: 'Rozmawiasz z AI', greeting: 'Cześć!', messages: [] };

function setup(fake: Partial<AdvisorService>) {
  localStorage.clear();
  TestBed.configureTestingModule({ providers: [...testProviders, { provide: AdvisorService, useValue: fake }] });
  return TestBed.createComponent(AdvisorWidget).componentInstance;
}

describe('AdvisorWidget', () => {
  it('zapisuje odpowiedź ze strumienia z rekomendacjami i ogłasza ją czytnikowi', async () => {
    const w = setup({
      open: async () => session,
      send: async (_id: string, _m: string, on: StreamHandlers) => {
        on.delta('Polecam ');
        on.delta('„Lis”.');
        on.recommendations([{ screeningId: 17, title: 'Lis', hallName: 'Sala 2', startsAt: '2026-12-18T19:00:00Z', reason: 'Animacja' }]);
      },
    });
    await w.start();
    expect(w.session()?.notice).toBe('Rozmawiasz z AI');
    w.draft.set('coś dla dzieci');
    await w.send();
    expect(w.messages().map((m) => m.role)).toEqual(['user', 'assistant']);
    expect(w.messages()[1].text).toBe('Polecam „Lis”.');
    expect(w.messages()[1].recommendations?.[0].screeningId).toBe(17);
    expect(w.announcement()).toContain('Polecam „Lis”.');
    expect(w.sending()).toBe(false);
  });

  it('przy 503 cofa wiadomość, oddaje tekst i odsyła do wyszukiwarki', async () => {
    const w = setup({
      open: async () => session,
      send: async () => {
        throw new AdvisorError(503, 'Doradca chwilowo nie działa.', true);
      },
    });
    await w.start();
    w.draft.set('komedia');
    await w.send();
    expect(w.messages()).toEqual([]);
    expect(w.draft()).toBe('komedia');
    expect(w.error()).toEqual({ text: 'Doradca chwilowo nie działa.', search: true });
  });

  it('po wygaśnięciu zapisanej rozmowy otwiera nową', async () => {
    let opened = 0;
    const w = setup({ restore: async () => null, open: async () => (opened++, { ...session, sessionId: 'new' }) });
    localStorage.setItem('advisor_session', JSON.stringify({ sessionId: 'old', notice: '', greeting: '' }));
    await w.start();
    expect(opened).toBe(1);
    expect(w.session()?.sessionId).toBe('new');
    expect(w.info()).toContain('wygasła');
  });

  it('blokuje wysyłkę wiadomości dłuższej niż 1000 znaków', async () => {
    const w = setup({ open: async () => session });
    await w.start();
    w.draft.set('a'.repeat(1001));
    expect(w.canSend()).toBe(false);
  });
});
