import { TestBed } from '@angular/core/testing';
import { MovieService } from './movie-service';
import { testProviders } from '../testing/test-providers';

describe('MovieService', () => {
  it('should be created', () => {
    TestBed.configureTestingModule({ providers: testProviders });
    expect(TestBed.inject(MovieService)).toBeTruthy();
  });
});
