import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useCallback, useEffect, useRef, useState } from 'react';

import type { BootstrapData } from '@/api/bootstrap';
import type { HomeAction, HomeReading } from '@/api/home';
import { useAuthenticatedApi } from '@/auth/auth-context';

export function useHomeReading(home: HomeReading | undefined, refresh: () => Promise<void>) {
  const request = useAuthenticatedApi();
  const client = useQueryClient();
  const saving = useRef(false);
  const [notice, setNotice] = useState<{ first: boolean; passage?: string; action: HomeAction['action'] } | null>(null);
  const dismissNotice = useCallback(() => setNotice(null), []);
  const rollover = home?.next_day_at;
  const mutation = useMutation({
    retry: false,
    networkMode: 'always',
    mutationFn: async ({ body, passage }: { body: HomeAction & { revision: string }; passage?: string }) => {
      const result = await request<{ first: boolean }>('/api/v1/home/reading', { method: 'POST', body });
      return { ...result, passage, action: body.action };
    },
    onSettled: async (result) => {
      // A lost response may still mean the reading was saved.
      void client.invalidateQueries({ queryKey: ['plans'] });
      void client.invalidateQueries({ queryKey: ['reading-history'] });
      await client.invalidateQueries({ queryKey: ['bootstrap'] });
      if (result) setNotice(result);
      saving.current = false;
    },
  });

  const { reset } = mutation;
  useEffect(() => {
    if (!rollover) return;
    const timer = setInterval(() => {
      if (!saving.current && Date.now() >= rollover) void refresh();
    }, 60000);
    return () => clearInterval(timer);
  }, [refresh, rollover]);

  useEffect(() => {
    if (mutation.isIdle || mutation.isPending) return;
    const timer = setTimeout(reset, mutation.isError ? 12000 : 6000);
    return () => clearTimeout(timer);
  }, [mutation.isIdle, mutation.isPending, mutation.isError, reset]);

  function save(action: HomeAction) {
    const cached = client.getQueryState<BootstrapData>(['bootstrap']);
    if (!home || saving.current || cached?.status !== 'success' ||
      cached.fetchStatus !== 'idle' || cached.data?.home?.revision !== home.revision) return;
    saving.current = true;
    setNotice(null);
    const chapter = [home.starter, ...home.suggestions, ...(home.plan?.chapters ?? [])].find(
      (item) => item && item.book_id === action.book_id && item.chapter === action.chapter,
    );
    mutation.mutate({
      body: { ...action, revision: home.revision },
      passage: chapter ? chapter.book_name + ' ' + chapter.chapter : undefined,
    });
  }

  return { mutation, save, notice, dismissNotice };
}
