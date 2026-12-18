export interface SseEvent {
  event: string;
  data: string;
}

/**
 * Parser strumienia Server-Sent Events czytanego kawałkami przez `fetch` (EventSource nie obsługuje POST).
 * Zdarzenia rozdziela pusta linia; kawałek może urwać się w dowolnym miejscu, więc resztę trzymamy w buforze.
 */
export class SseParser {
  private buffer = '';
  /** „\r” z końca kawałka: może to być pierwsza połowa „\r\n”, więc czeka na następny kawałek. */
  private pendingCr = false;

  push(chunk: string): SseEvent[] {
    let text = (this.pendingCr ? '\r' : '') + chunk;
    this.pendingCr = text.endsWith('\r');
    if (this.pendingCr) text = text.slice(0, -1);
    this.buffer += text.replace(/\r\n?/g, '\n');
    const events: SseEvent[] = [];
    let end: number;
    while ((end = this.buffer.indexOf('\n\n')) !== -1) {
      const block = this.buffer.slice(0, end);
      this.buffer = this.buffer.slice(end + 2);
      const parsed = parseBlock(block);
      if (parsed) events.push(parsed);
    }
    return events;
  }

  /** Ostatnie zdarzenie bez pustej linii na końcu strumienia. */
  flush(): SseEvent[] {
    const rest = this.buffer.trim();
    this.buffer = '';
    this.pendingCr = false;
    const parsed = rest ? parseBlock(rest) : null;
    return parsed ? [parsed] : [];
  }
}

function parseBlock(block: string): SseEvent | null {
  let event = 'message';
  const data: string[] = [];
  for (const line of block.split('\n')) {
    if (!line || line.startsWith(':')) continue; // komentarz / ping
    const colon = line.indexOf(':');
    const field = colon === -1 ? line : line.slice(0, colon);
    const value = colon === -1 ? '' : line.slice(colon + 1).replace(/^ /, '');
    if (field === 'event') event = value;
    else if (field === 'data') data.push(value);
  }
  return data.length ? { event, data: data.join('\n') } : null;
}
