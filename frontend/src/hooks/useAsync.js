import { useCallback, useEffect, useState } from 'react';

/**
 * Runs an async loader whenever its dependencies change and tracks
 * { data, loading, error }. Ignores responses from stale requests so a slow
 * earlier request can't overwrite newer results.
 */
export function useAsync(loader, deps) {
  const [state, setState] = useState({ data: null, loading: true, error: '' });
  const [version, setVersion] = useState(0);

  useEffect(() => {
    let current = true;
    setState((s) => ({ ...s, loading: true, error: '' }));
    loader()
      .then((data) => current && setState({ data, loading: false, error: '' }))
      .catch((error) => current && setState((s) => ({ ...s, loading: false, error: error.message })));
    return () => {
      current = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [...deps, version]);

  const reload = useCallback(() => setVersion((v) => v + 1), []);
  return { ...state, reload };
}
