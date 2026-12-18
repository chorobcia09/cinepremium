import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Upcoming } from './upcoming';
import { testProviders, sampleMovie } from '../../../../testing/test-providers';

describe('Upcoming', () => {
  let component: Upcoming;
  let fixture: ComponentFixture<Upcoming>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [Upcoming],
      providers: testProviders,
    }).compileComponents();

    fixture = TestBed.createComponent(Upcoming);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('moviesData', [sampleMovie]);
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
