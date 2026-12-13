import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useRef, useState } from 'react';
import { AppState } from 'react-native';

import type { PlanAction, PlanState } from '@/api/plans';
import { useAuthenticatedApi } from '@/auth/auth-context';

const plansKey = ['plans'];

export function usePlans() {
  const request = useAuthenticatedApi();
  const client = useQueryClient();
  const router = useRouter();
  const saving = useRef(false);
  const focused = useRef(false);
  const waiting = useRef<PlanAction | null>(null);
  const [checking, setChecking] = useState<PlanAction | null>(null);
  const [changed, setChanged] = useState(false);
  const [notice, setNotice] = useState(false);
  const dismissNotice = useCallback(() => setNotice(false), []);
  const query = useQuery({
    queryKey: plansKey,
    queryFn: async () => (await request<{ data: PlanState }>('/api/v1/plans')).data,
  });
  const { refetch } = query;

  useFocusEffect(useCallback(() => {
    focused.current = true;
    function leave() {
      waiting.current = null;
      setChecking(null);
      setNotice(false);
    }
    if (!saving.current) void refetch({ cancelRefetch: false });
    const listener = AppState.addEventListener('change', (state) => {
      focused.current = state === 'active';
      if (state === 'background') leave();
      if (state === 'active' && !saving.current) void refetch({ cancelRefetch: false });
    });
    return () => {
      focused.current = false;
      leave();
      listener.remove();
    };
  }, [refetch]));

  const mutation = useMutation({
    retry: false,
    networkMode: 'always',
    mutationFn: ({ slug, body }: { slug: string; body: PlanAction & { revision: string } }) =>
      request<void>(`/api/v1/plans/${encodeURIComponent(slug)}`, { method: 'POST', body }),
    // An interrupted response may still have committed. Reconcile before offering another action.
    onSettled: async () => {
      // Refresh other tabs in parallel. Only Plans supplies the revision for the next write.
      void client.invalidateQueries({ queryKey: ['bootstrap'] });
      void client.invalidateQueries({ queryKey: ['reading-history'] });
      await client.invalidateQueries({ queryKey: plansKey });
      saving.current = false;
    },
  });

  async function save(slug: string, action: PlanAction) {
    if (saving.current || waiting.current || !query.data || query.isError) return;
    const { revision } = query.data;
    setNotice(false);
    setChanged(false);

    // Join the entry GET. Never transfer a tap to another account, reading day or revision.
    if (client.isFetching({ queryKey: plansKey })) {
      if (action.action === 'start' || action.action === 'resume') return;
      waiting.current = action;
      setChecking(action);
      const result = await refetch({ cancelRefetch: false });
      if (waiting.current !== action) return;
      waiting.current = null;
      setChecking(null);
      if (result.isError) return;
    }
    if (client.getQueryData<PlanState>(plansKey)?.revision !== revision) {
      setChanged(true);
      return;
    }

    saving.current = true;
    mutation.mutate({ slug, body: { ...action, revision } }, {
      onSuccess: () => {
        if (action.action === 'start' || action.action === 'resume') return router.dismissAll();
        if (focused.current && client.getQueryState(plansKey)?.status === 'success') setNotice(true);
      },
    });
  }

  function retry() {
    // Resetting a pending mutation detaches its navigation and feedback callbacks.
    if (saving.current || waiting.current || mutation.isPending) return;
    setChanged(false);
    setNotice(false);
    mutation.reset();
    void refetch();
  }

  return {
    query, mutation, save, retry, notice, dismissNotice, checking, changed,
    busy: mutation.isPending || query.isFetching,
  };
}
