// Each string resolves to its key, so tests can see which string was used.
export const getString = jest.fn((key) => Promise.resolve(key));
export const getStrings = jest.fn((requests) => Promise.resolve(requests.map((r) => r.key)));
