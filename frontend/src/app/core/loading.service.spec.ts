import { TestBed } from '@angular/core/testing';
import { LoadingService } from './loading.service';

describe('LoadingService', () => {
  beforeEach(() => vi.useFakeTimers());
  afterEach(() => vi.useRealTimers());

  it('shows the indicator only after 300 ms (NFR-UZY-05)', () => {
    const loading = TestBed.inject(LoadingService);
    loading.start();
    vi.advanceTimersByTime(299);
    expect(loading.visible()).toBe(false);
    vi.advanceTimersByTime(1);
    expect(loading.visible()).toBe(true);
    loading.stop();
    expect(loading.visible()).toBe(false);
  });
});
