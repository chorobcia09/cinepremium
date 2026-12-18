import { ComponentFixture, TestBed } from '@angular/core/testing';
import { MovieDetails } from './movie-details';
import { HttpTestingController } from '@angular/common/http/testing';
import { testProviders } from '../../testing/test-providers';

describe('MovieDetails', () => {
  let component: MovieDetails;
  let fixture: ComponentFixture<MovieDetails>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [MovieDetails],
      providers: testProviders,
    }).compileComponents();

    fixture = TestBed.createComponent(MovieDetails);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('id', '1');
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });

  it('pobiera film tylko raz (bez pętli zapytań)', async () => {
    const http = TestBed.inject(HttpTestingController);
    const movie = { id: 1, title: 'Echo', description: '', genre: 'Dramat', durationMin: 100, rating: 7, releaseDate: '2026-12-01',
      posterUrl: '', bannerUrl: '', featuredImageUrl: null, trailerUrl: null };
    http.expectOne((r) => r.url.endsWith('/movies/1')).flush({ data: movie });
    for (let i = 0; i < 3; i++) {
      await new Promise((r) => setTimeout(r, 400));
      fixture.detectChanges();
      await fixture.whenStable();
    }
    expect(http.match((r) => r.url.endsWith('/movies/1')).length).toBe(0);
    expect(component.state()).toBe('ready');
  });
});
