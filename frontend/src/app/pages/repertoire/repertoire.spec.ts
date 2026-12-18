import { TestBed } from '@angular/core/testing';
import { HttpTestingController } from '@angular/common/http/testing';
import { Repertoire } from './repertoire';
import { testProviders, sampleMovie } from '../../testing/test-providers';

const apiMovie = (id: number, title: string, genre: string) => ({
  ...sampleMovie, id, title, genre, rating: 8.1, durationMin: 120, featuredImageUrl: null,
});

describe('Repertoire', () => {
  it('pokazuje filmy i buduje listę gatunków bez powtórzeń', async () => {
    TestBed.configureTestingModule({ providers: testProviders });
    const fixture = TestBed.createComponent(Repertoire);
    const http = TestBed.inject(HttpTestingController);
    fixture.detectChanges();

    const data = [apiMovie(1, 'Echo', 'Dramat'), apiMovie(2, 'Burza', 'Akcja'), apiMovie(3, 'Cisza', 'Dramat')];
    http.match((r) => r.url.endsWith('/movies')).forEach((r) => r.flush({ data }));
    await new Promise((r) => setTimeout(r));
    await fixture.whenStable();

    expect(fixture.componentInstance.genres()).toEqual(['Akcja', 'Dramat']);
    expect(fixture.componentInstance.movies()?.length).toBe(3);
  });
});
