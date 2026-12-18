import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Hero } from './hero';
import { testProviders, sampleMovie } from '../../../../testing/test-providers';

describe('Hero', () => {
  let component: Hero;
  let fixture: ComponentFixture<Hero>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [Hero],
      providers: testProviders,
    }).compileComponents();

    fixture = TestBed.createComponent(Hero);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('movieData', sampleMovie);
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
