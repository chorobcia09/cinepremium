import { ComponentFixture, TestBed } from '@angular/core/testing';
import { UpcomingMovieCard } from './upcoming-movie-card';
import { testProviders, sampleMovie } from '../../../../../testing/test-providers';

describe('UpcomingMovieCard', () => {
  let component: UpcomingMovieCard;
  let fixture: ComponentFixture<UpcomingMovieCard>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [UpcomingMovieCard],
      providers: testProviders,
    }).compileComponents();

    fixture = TestBed.createComponent(UpcomingMovieCard);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('movieData', sampleMovie);
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
