type Client = typeof import('../client') &
  Pick<typeof import('../chat'), 'getMe' | 'login' | 'logout'> &
  Pick<typeof import('../token'), 'getToken'>;

interface FakeResponse {
  ok: boolean;
  status: number;
  json: () => Promise<unknown>;
}

function reply(status: number, body: unknown = {}): FakeResponse {
  return { ok: status >= 200 && status < 300, status, json: async () => body };
}

function unreadable(status: number): FakeResponse {
  return {
    ok: false,
    status,
    json: async () => {
      throw new SyntaxError('Unexpected token <');
    },
  };
}

const fetchMock = jest.fn();

let platform = 'web';
const secureStore = new Map<string, string>();

function loadClient(): Client {
  jest.resetModules();
  jest.doMock('react-native', () => ({ Platform: { OS: platform } }));
  jest.doMock('expo-secure-store', () => ({
    getItemAsync: async (key: string) => secureStore.get(key) ?? null,
    setItemAsync: async (key: string, value: string) => void secureStore.set(key, value),
    deleteItemAsync: async (key: string) => void secureStore.delete(key),
  }));
  const client = jest.requireActual<typeof import('../client')>('../client');
  const { getMe, login, logout } = jest.requireActual<typeof import('../chat')>('../chat');
  const { getToken } = jest.requireActual<typeof import('../token')>('../token');
  return { ...client, getMe, login, logout, getToken };
}

function callsTo(path: string) {
  return fetchMock.mock.calls.filter(([url]) => url === path);
}

describe('API client on web', () => {
  beforeEach(() => {
    platform = 'web';
    secureStore.clear();
    fetchMock.mockReset();
    globalThis.fetch = fetchMock as unknown as typeof fetch;
    Object.defineProperty(globalThis, 'document', { value: { cookie: 'theme=dark; XSRF-TOKEN=abc%3D%3D; other=1' }, configurable: true });
  });

  afterEach(() => {
    Reflect.deleteProperty(globalThis, 'document');
  });

  it('bootstraps the CSRF cookie once and sends the decoded token on a write', async () => {
    fetchMock.mockResolvedValue(reply(200, { ok: true }));
    const { apiJson } = loadClient();

    await apiJson('/api/threads/7/messages', { method: 'POST', body: '{"body":"hi"}' });
    await apiJson('/api/threads/7/retry', { method: 'POST' });

    expect(callsTo('/sanctum/csrf-cookie')).toHaveLength(1);
    expect(fetchMock.mock.calls[0]).toEqual(['/sanctum/csrf-cookie', { credentials: 'include' }]);
    const [, init] = callsTo('/api/threads/7/messages')[0];
    expect(init).toMatchObject({
      method: 'POST',
      credentials: 'include',
      headers: { Accept: 'application/json', 'X-XSRF-TOKEN': 'abc==', 'Content-Type': 'application/json' },
    });
    expect(callsTo('/api/threads/7/retry')[0][1].headers).not.toHaveProperty('Content-Type');
  });

  it('reads without the CSRF bootstrap or token', async () => {
    fetchMock.mockResolvedValue(reply(200, { data: [] }));
    const { apiJson } = loadClient();

    await apiJson('/api/inbox');

    expect(callsTo('/sanctum/csrf-cookie')).toHaveLength(0);
    expect(fetchMock.mock.calls[0][1].headers).toEqual({ Accept: 'application/json' });
  });

  it('fetches a fresh CSRF cookie after a 419', async () => {
    fetchMock.mockResolvedValue(reply(200));
    const { apiJson, ApiError } = loadClient();
    await apiJson('/api/threads/7/retry', { method: 'POST' });
    expect(callsTo('/sanctum/csrf-cookie')).toHaveLength(1);

    fetchMock.mockResolvedValueOnce(reply(419, { title: 'Session expired', status: 419, detail: 'The CSRF token is missing or has expired.' }));
    await expect(apiJson('/api/threads/7/retry', { method: 'POST' })).rejects.toBeInstanceOf(ApiError);
    expect(callsTo('/sanctum/csrf-cookie')).toHaveLength(1);

    await apiJson('/api/threads/7/retry', { method: 'POST' });
    expect(callsTo('/sanctum/csrf-cookie')).toHaveLength(2);
  });

  it('throws an ApiError that carries the status and the problem body', async () => {
    const problem = {
      title: 'Validation failed',
      status: 422,
      detail: 'The request did not pass validation.',
      errors: { body: ['The body field is required.'] },
    };
    fetchMock.mockResolvedValue(reply(422, problem));
    const { apiJson, ApiError } = loadClient();

    const error = await apiJson('/api/inbox').catch((caught: unknown) => caught);

    expect(error).toBeInstanceOf(ApiError);
    expect(error).toMatchObject({ name: 'ApiError', status: 422, problem, message: 'The request did not pass validation.' });
  });

  it('falls back to a plain message when the error body is not JSON', async () => {
    fetchMock.mockResolvedValue(unreadable(502));
    const { apiJson } = loadClient();

    await expect(apiJson('/api/inbox')).rejects.toMatchObject({ status: 502, problem: null, message: 'Request failed with status 502' });
  });

  it('resolves a 204 with undefined and does not read a body', async () => {
    const response = { ok: true, status: 204, json: jest.fn() };
    fetchMock.mockResolvedValue(response);
    const { apiJson } = loadClient();

    await expect(apiJson('/api/logout', { method: 'POST' })).resolves.toBeUndefined();
    expect(response.json).not.toHaveBeenCalled();
  });

  it('treats a 401 from /api/me as signed out, and any other failure as an error', async () => {
    const { getMe, ApiError } = loadClient();

    fetchMock.mockResolvedValueOnce(reply(401, { title: 'Unauthenticated', status: 401, detail: 'Unauthenticated.' }));
    await expect(getMe()).resolves.toBeNull();

    fetchMock.mockResolvedValueOnce(reply(500, { title: 'Server error', status: 500, detail: 'Something went wrong.' }));
    await expect(getMe()).rejects.toBeInstanceOf(ApiError);

    fetchMock.mockResolvedValueOnce(reply(200, { data: { id: 1, name: 'Fan', role: 'fan' } }));
    await expect(getMe()).resolves.toMatchObject({ id: 1, role: 'fan' });
  });
});

describe('API client on a native platform', () => {
  const problem401 = { title: 'Unauthenticated', status: 401, detail: 'Unauthenticated.' };

  beforeEach(() => {
    platform = 'android';
    secureStore.clear();
    fetchMock.mockReset();
    globalThis.fetch = fetchMock as unknown as typeof fetch;
    Object.defineProperty(globalThis, 'document', { get: () => { throw new Error('document must not be touched on native'); }, configurable: true });
  });

  afterEach(() => {
    Reflect.deleteProperty(globalThis, 'document');
  });

  it('logs in for a token, stores it in secure storage and returns the user', async () => {
    fetchMock.mockResolvedValue(reply(201, { data: { id: 3, name: 'Nova', role: 'creator' }, token: '7|secret' }));
    const { login, getToken } = loadClient();

    await expect(login('nova@example.test', 'pw')).resolves.toMatchObject({ role: 'creator' });

    expect(fetchMock).toHaveBeenCalledTimes(1);
    const [url, init] = fetchMock.mock.calls[0];
    expect(url).toBe('/api/login/token');
    expect(JSON.parse(init.body)).toEqual({ email: 'nova@example.test', password: 'pw', device_name: 'android app' });
    expect(init.credentials).toBe('omit');
    expect(init.headers).not.toHaveProperty('X-XSRF-TOKEN');
    expect(secureStore.get('creatorchat_api_token')).toBe('7|secret');
    await expect(getToken()).resolves.toBe('7|secret');
  });

  it('sends the stored token as a bearer on reads and writes without a CSRF bootstrap', async () => {
    secureStore.set('creatorchat_api_token', '7|secret');
    fetchMock.mockResolvedValue(reply(200, { ok: true }));
    const { apiJson } = loadClient();

    await apiJson('/api/inbox');
    await apiJson('/api/threads/7/messages', { method: 'POST', body: '{"body":"hi"}' });

    expect(fetchMock.mock.calls.map(([url]) => url)).toEqual(['/api/inbox', '/api/threads/7/messages']);
    for (const [, init] of fetchMock.mock.calls) {
      expect(init.headers).toMatchObject({ Authorization: 'Bearer 7|secret' });
      expect(init.headers).not.toHaveProperty('X-XSRF-TOKEN');
      expect(init.credentials).toBe('omit');
    }
    expect(fetchMock.mock.calls[1][1].headers).toMatchObject({ 'Content-Type': 'application/json' });
  });

  it('is signed out without a request when there is no token', async () => {
    const { getMe } = loadClient();

    await expect(getMe()).resolves.toBeNull();

    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('drops a token the server no longer accepts', async () => {
    secureStore.set('creatorchat_api_token', '7|expired');
    fetchMock.mockResolvedValue(reply(401, problem401));
    const { getMe } = loadClient();

    await expect(getMe()).resolves.toBeNull();

    expect(secureStore.has('creatorchat_api_token')).toBe(false);
  });

  it('deletes the token on sign-out, even when the server cannot be reached', async () => {
    secureStore.set('creatorchat_api_token', '7|secret');
    fetchMock.mockResolvedValue({ ok: true, status: 204, json: jest.fn() });
    const { logout, getToken } = loadClient();

    await logout();
    expect(fetchMock.mock.calls[0][0]).toBe('/api/logout');
    expect(secureStore.has('creatorchat_api_token')).toBe(false);
    await expect(getToken()).resolves.toBeNull();

    secureStore.set('creatorchat_api_token', '8|again');
    const second = loadClient();
    fetchMock.mockRejectedValue(new TypeError('Network request failed'));
    await expect(second.logout()).rejects.toThrow('Network request failed');
    expect(secureStore.has('creatorchat_api_token')).toBe(false);
  });
});

describe('web login', () => {
  beforeEach(() => {
    platform = 'web';
    secureStore.clear();
    fetchMock.mockReset();
    globalThis.fetch = fetchMock as unknown as typeof fetch;
    Object.defineProperty(globalThis, 'document', { value: { cookie: 'XSRF-TOKEN=abc' }, configurable: true });
  });

  afterEach(() => {
    Reflect.deleteProperty(globalThis, 'document');
  });

  it('keeps the cookie login and never touches secure storage', async () => {
    fetchMock.mockResolvedValue(reply(200, { data: { id: 1, name: 'Fan', role: 'fan' } }));
    const { login } = loadClient();

    await login('fan@example.test', 'pw');

    expect(fetchMock.mock.calls.map(([url]) => url)).toEqual(['/sanctum/csrf-cookie', '/api/login']);
    expect(fetchMock.mock.calls[1][1]).toMatchObject({ credentials: 'include', headers: { 'X-XSRF-TOKEN': 'abc' } });
    expect(JSON.parse(fetchMock.mock.calls[1][1].body)).toEqual({ email: 'fan@example.test', password: 'pw' });
    expect(secureStore.size).toBe(0);
  });
});
