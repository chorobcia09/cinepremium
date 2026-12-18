import { ComponentFixture, TestBed } from '@angular/core/testing';
import { NowPlaying } from './now-playing';
import { testProviders, sampleMovie } from '../../../../testing/test-providers';

describe('NowPlaying', () => {
  let component: NowPlaying;
  let fixture: ComponentFixture<NowPlaying>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [NowPlaying],
      providers: testProviders,
    }).compileComponents();

    fixture = TestBed.createComponent(NowPlaying);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('moviesData', [sampleMovie]);
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
