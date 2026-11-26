import { safeReturnPath } from '../returnTo';

describe('safeReturnPath', () => {
  it.each(['/nova', '/fans/demofan1', '/settings'])('keeps the in-app path %s', (path) => {
    expect(safeReturnPath(path)).toBe(path);
  });

  it('keeps a query string and takes the first of repeated values', () => {
    expect(safeReturnPath(['/fans/demofan1?tab=1', '/inbox'])).toBe('/fans/demofan1?tab=1');
  });

  it.each([undefined, '', '/', 'nova', '//evil.example', 'https://evil.example/x', '/\\evil.example', 'javascript:alert(1)'])(
    'drops %p so a crafted link cannot send people elsewhere',
    (value) => {
      expect(safeReturnPath(value)).toBeNull();
    },
  );
});
