import { SseParser } from './sse';

describe('SseParser', () => {
  it('składa zdarzenia z kawałków urwanych w dowolnym miejscu', () => {
    const p = new SseParser();
    const stream = 'event: delta\ndata: {"text":"Ala "}\n\nevent: delta\r\ndata: {"text":"ma kota"}\r\n\r\n: ping\n\nevent: done\ndata: {"recommendations":0}\n\n';
    const events = [];
    for (let i = 0; i < stream.length; i += 7) events.push(...p.push(stream.slice(i, i + 7)));
    events.push(...p.flush());
    expect(events.map((e) => e.event)).toEqual(['delta', 'delta', 'done']);
    expect(events.map((e) => JSON.parse(e.data).text ?? '').join('')).toBe('Ala ma kota');
  });

  it('oddaje ostatnie zdarzenie bez pustej linii na końcu', () => {
    const p = new SseParser();
    expect(p.push('event: done\ndata: {}')).toEqual([]);
    expect(p.flush()).toEqual([{ event: 'done', data: '{}' }]);
  });
});
