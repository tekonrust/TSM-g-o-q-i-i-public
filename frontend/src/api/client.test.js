import { api, setAccessToken, setSessionExpiredHandler } from './client.js';

const json = (status, body) => ({ status, ok: status >= 200 && status < 300, json: async () => body });

describe('api client', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('refreshes once on 401 and retries with the new token', async () => {
    setAccessToken('expired');
    const fetchMock = vi
      .fn()
      .mockResolvedValueOnce(json(401, { error: { message: 'Token has expired.' } }))
      .mockResolvedValueOnce(json(200, { access_token: 'fresh', user: {} }))
      .mockResolvedValueOnce(json(200, { data: ['ok'] }));
    vi.stubGlobal('fetch', fetchMock);

    await expect(api('/tasks')).resolves.toEqual({ data: ['ok'] });
    expect(fetchMock.mock.calls[1][0]).toBe('/api/auth/refresh');
    expect(fetchMock.mock.calls[2][1].headers.Authorization).toBe('Bearer fresh');
  });

  it('shares one refresh between concurrent 401s', async () => {
    setAccessToken('expired');
    const fetchMock = vi.fn((url) =>
      Promise.resolve(url.endsWith('/auth/refresh') ? json(200, { access_token: 'fresh' }) : json(fetchMock.retry ? 200 : 401, {})),
    );
    vi.stubGlobal('fetch', fetchMock);
    const first = api('/tasks');
    const second = api('/tasks?page=2');
    fetchMock.retry = true;
    await Promise.all([first, second]);

    expect(fetchMock.mock.calls.filter(([url]) => url.endsWith('/auth/refresh'))).toHaveLength(1);
  });

  it('signals session expiry when the refresh fails', async () => {
    const expired = vi.fn();
    setSessionExpiredHandler(expired);
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(json(401, { error: { message: 'No session.' } })));

    await expect(api('/tasks')).rejects.toMatchObject({ status: 401 });
    expect(expired).toHaveBeenCalled();
  });

  it('exposes field errors from 422 responses', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(json(422, { error: { message: 'Some fields are invalid.', fields: { title: 'Title is required.' } } })));

    await expect(api('/tasks', { method: 'POST', body: {} })).rejects.toMatchObject({ status: 422, fields: { title: 'Title is required.' } });
  });
});
