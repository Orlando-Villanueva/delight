import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useRef } from 'react';
import { AppState } from 'react-native';

import type { PlanAction, PlanState } from '@/api/plans';
import { useAuthenticatedApi } from '@/auth/auth-context';

const plansKey = ['plans'];

export function usePlans() {
  const request = useAuthenticatedApi();
  const client = useQueryClient();
  const router = useRouter();
  const saving = useRef(false);
  const query = useQuery({
    queryKey: plansKey,
    queryFn: async () => (await request<{ data: PlanState }>('/api/v1/plans')).data,
  });
  const { refetch } = query;

  useFocusEffect(useCallback(() => {
    void refetch();
    const listener = AppState.addEventListener('change', (state) => {
      if (state === 'active') void refetch();
    });
    return () => listener.remove();
  }, [refetch]));

  const mutation = useMutation({
    retry: false,
    networkMode: 'always',
    mutationFn: ({ slug, body }: { slug: string; body: PlanAction & { revision: string } }) =>
      request<void>(`/api/v1/plans/${encodeURIComponent(slug)}`, { method: 'POST', body }),
    // An interrupted response may still have committed. Reconcile before offering another action.
    onSettled: async () => {
      await Promise.all([plansKey, ['bootstrap'], ['reading-history']].map((queryKey) =>
        client.invalidateQueries({ queryKey }),
      ));
      saving.current = false;
    },
  });

  function save(slug: string, action: PlanAction) {
    if (saving.current || !query.data || query.isFetching || query.isError) return;
    saving.current = true;
    mutation.mutate({ slug, body: { ...action, revision: query.data.revision } }, {
      onSuccess: () => {
        if (action.action === 'start' || action.action === 'resume') router.dismissAll();
      },
    });
  }

  return { query, mutation, save, busy: mutation.isPending || query.isFetching };
}
