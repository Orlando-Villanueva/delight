import { MaterialCommunityIcons } from '@expo/vector-icons';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  AppState,
  type AppStateStatus,
  Pressable,
  RefreshControl,
  ScrollView,
  Text,
  View,
} from 'react-native';

import {
  fetchReadingHistoryPage,
  hasPartialReadingHistoryOverlap,
  mergeReadingHistoryPages,
  type ReadingHistoryDay,
  type ReadingHistoryGroup,
  type ReadingHistoryPage,
} from '@/api/reading-history';
import { fetchBootstrap } from '@/api/bootstrap';
import { useAuthenticatedApi } from '@/auth/auth-context';
import { ReadingHistoryDetails } from '@/components/reading-history-details';
import { TransientNotice } from '@/components/transient-notice';
import { readingRemovalNotice } from '@/features/reading-log/removal-notice';
import { themeTokens } from '@/theme/tokens';
import { useTheme } from '@/theme/use-theme';

function useReadingHistory(refreshReadTodayStatus: () => Promise<{ isSuccess: boolean }>) {
  const request = useAuthenticatedApi();
  const queryClient = useQueryClient();
  const [loadedPages, setLoadedPages] = useState<ReadingHistoryPage[]>([]);
  const [isLoadingMore, setIsLoadingMore] = useState(false);
  const [loadMoreError, setLoadMoreError] = useState<Error | null>(null);
  const isLoadingMoreRef = useRef(false);
  const refreshGenerationRef = useRef(0);
  const mutationRefreshRef = useRef<Promise<ReadingHistoryDay[]> | null>(null);

  const initialPage = useQuery({
    queryKey: ['reading-history', 1],
    queryFn: () => fetchReadingHistoryPage(request, 1),
  });
  const { refetch } = initialPage;

  // Later pages are valid only for the first page they were loaded against.
  // A Home checkoff can shift every page boundary without a pull-to-refresh.
  const pages = useMemo(() => {
    if (!initialPage.data) return [];
    return loadedPages[0] === initialPage.data ? loadedPages : [initialPage.data];
  }, [initialPage.data, loadedPages]);
  const days = useMemo(() => mergeReadingHistoryPages(pages), [pages]);
  const lastLoadedPage = pages.at(-1)?.currentPage ?? 0;
  const lastPage = pages.at(-1)?.lastPage ?? 0;
  const hasNextPage = initialPage.data !== undefined && lastLoadedPage < lastPage;

  const refresh = useCallback(async () => {
    if (mutationRefreshRef.current) {
      await mutationRefreshRef.current.catch(() => undefined);
      return;
    }
    const refreshGeneration = ++refreshGenerationRef.current;
    setLoadMoreError(null);
    const [result] = await Promise.all([
      refetch(),
      refreshReadTodayStatus(),
    ]);

    if (refreshGeneration === refreshGenerationRef.current && result.isSuccess) {
      setLoadedPages([]);
    }
  }, [refetch, refreshReadTodayStatus]);

  useEffect(() => {
    function refreshWhenForegrounded(nextAppState: AppStateStatus) {
      if (nextAppState === 'active') {
        void refresh();
      }
    }

    return AppState.addEventListener('change', refreshWhenForegrounded).remove;
  }, [refresh]);

  const loadMore = useCallback(async () => {
    if (!hasNextPage || isLoadingMoreRef.current) {
      return;
    }

    isLoadingMoreRef.current = true;
    const refreshGeneration = refreshGenerationRef.current;
    setIsLoadingMore(true);
    setLoadMoreError(null);

    try {
      const page = await fetchReadingHistoryPage(request, lastLoadedPage + 1);

      if (refreshGeneration !== refreshGenerationRef.current ||
          queryClient.getQueryData(['reading-history', 1]) !== pages[0]) {
        return;
      }

      if (hasPartialReadingHistoryOverlap(pages, page)) {
        await refresh();

        return;
      }

      if (!pages.some((existing) => existing.currentPage === page.currentPage)) {
        setLoadedPages([...pages, page]);
      }
    } catch (error) {
      if (refreshGeneration === refreshGenerationRef.current) {
        setLoadMoreError(error instanceof Error ? error : new Error('The next page could not be loaded.'));
      }
    } finally {
      isLoadingMoreRef.current = false;
      setIsLoadingMore(false);
    }
  }, [hasNextPage, lastLoadedPage, pages, queryClient, refresh, request]);

  const refreshAfterMutation = useCallback((minimumPages = 0) => {
    if (mutationRefreshRef.current) {
      return mutationRefreshRef.current;
    }
    const refreshMutation = async () => {
      ++refreshGenerationRef.current;
      try {
        const refreshedPages = await Promise.all(Array.from(
          { length: Math.max(lastLoadedPage, minimumPages) }, (_, index) => fetchReadingHistoryPage(request, index + 1),
        ));
        const bootstrapResult = await refreshReadTodayStatus();
        if (!bootstrapResult.isSuccess) {
          throw new Error('Home could not refresh. Try refreshing again.');
        }
        const first = queryClient.setQueryData<ReadingHistoryPage>(['reading-history', 1], refreshedPages[0]);
        setLoadedPages(first ? [first, ...refreshedPages.slice(1)] : []);
        return mergeReadingHistoryPages(refreshedPages);
      } finally {
        mutationRefreshRef.current = null;
      }
    };
    mutationRefreshRef.current = refreshMutation();
    return mutationRefreshRef.current;
  }, [lastLoadedPage, queryClient, refreshReadTodayStatus, request]);

  return {
    days,
    isInitialLoading: initialPage.isLoading,
    isRefreshing: initialPage.isRefetching,
    initialError: initialPage.error instanceof Error ? initialPage.error : null,
    isLoadingMore,
    loadMoreError,
    refreshError:
      initialPage.isRefetchError && initialPage.error instanceof Error ? initialPage.error : null,
    hasNextPage,
    refresh,
    retryInitial: refetch,
    refreshAfterMutation,
    loadedPageCount: lastLoadedPage,
    loadMore,
  };
}

function useReadTodayStatus() {
  const request = useAuthenticatedApi();

  return useQuery({
    queryKey: ['bootstrap'],
    queryFn: () => fetchBootstrap(request),
  });
}

function formatDate(date: string): string {
  const [year, month, day] = date.split('-').map(Number);

  return new Intl.DateTimeFormat('en-CA', { dateStyle: 'full' }).format(new Date(year, month - 1, day, 12));
}

function formatTime(timestamp: string | null): string | null {
  if (!timestamp) {
    return null;
  }

  return new Intl.DateTimeFormat('en-CA', { hour: 'numeric', minute: '2-digit' }).format(new Date(timestamp));
}

function chapterCount(group: ReadingHistoryGroup): number {
  return (group.endChapter ?? group.startChapter) - group.startChapter + 1;
}

function multiChapterCountLabel(group: ReadingHistoryGroup): string | null {
  const count = chapterCount(group);

  return count > 1 ? `${count} chapters` : null;
}

const chapterCountGap = themeTokens.spacing.section;

export function canFitChapterCount(
  rowWidth: number,
  passageWidth: number,
  countWidth: number,
): boolean {
  return rowWidth > 0
    && passageWidth > 0
    && countWidth > 0
    && passageWidth + chapterCountGap + countWidth <= rowWidth;
}

function HistoryPassageHeading({
  passage,
  chapters,
}: {
  passage: string;
  chapters: string | null;
}) {
  const { colors } = useTheme();
  const [showCount, setShowCount] = useState(chapters !== null);
  const rowWidthRef = useRef(0);
  const passageWidthRef = useRef(0);
  const countWidthRef = useRef(0);

  const updateVisibility = useCallback(() => {
    if (chapters === null) {
      setShowCount(false);
      return;
    }

    if (rowWidthRef.current === 0 || passageWidthRef.current === 0 || countWidthRef.current === 0) {
      return;
    }

    setShowCount(canFitChapterCount(
      rowWidthRef.current,
      passageWidthRef.current,
      countWidthRef.current,
    ));
  }, [chapters]);

  return (
    <View
      style={{ flex: 1 }}
      onLayout={(event) => {
        rowWidthRef.current = event.nativeEvent.layout.width;
        updateVisibility();
      }}
    >
      <View style={{ alignItems: 'baseline', flexDirection: 'row' }}>
        <Text style={{ color: colors.text, fontSize: 18, fontWeight: '700', flexShrink: 1 }}>
          {passage}
        </Text>
        {chapters && showCount ? (
          <Text
            style={{
              color: colors.mutedText,
              fontSize: 15,
              marginLeft: 'auto',
              paddingLeft: chapterCountGap,
            }}
          >
            {chapters}
          </Text>
        ) : null}
      </View>
      {chapters ? (
        <View
          collapsable={false}
          importantForAccessibility="no-hide-descendants"
          pointerEvents="none"
          style={{ flexDirection: 'row', left: 0, opacity: 0, position: 'absolute', top: 0 }}
        >
          <Text
            accessible={false}
            importantForAccessibility="no"
            onLayout={(event) => {
              passageWidthRef.current = event.nativeEvent.layout.width;
              updateVisibility();
            }}
            style={{ fontSize: 18, fontWeight: '700' }}
          >
            {passage}
          </Text>
          <Text
            accessible={false}
            importantForAccessibility="no"
            onLayout={(event) => {
              countWidthRef.current = event.nativeEvent.layout.width;
              updateVisibility();
            }}
            style={{ fontSize: 15 }}
          >
            {chapters}
          </Text>
        </View>
      ) : null}
    </View>
  );
}

function ActionButton({
  label,
  accessibilityHint,
  onPress,
  tone = 'primary',
}: Readonly<{
  label: string;
  accessibilityHint: string;
  onPress: () => void;
  tone?: 'primary' | 'accent';
}>) {
  const { colors } = useTheme();
  const isAccent = tone === 'accent';

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={label}
      accessibilityHint={accessibilityHint}
      onPress={onPress}
      style={({ pressed }) => ({
        alignItems: 'center',
        justifyContent: 'center',
        minHeight: themeTokens.minimumTouchTarget,
        paddingHorizontal: 16,
        borderRadius: themeTokens.radius.control,
        borderCurve: 'continuous',
        backgroundColor: isAccent ? colors.accentAction : colors.primary,
        opacity: pressed ? 0.8 : 1,
      })}
    >
      <Text
        selectable
        style={{ color: isAccent ? colors.accentActionContrast : colors.primaryContrast, fontSize: 16, fontWeight: '700' }}
      >
        {label}
      </Text>
    </Pressable>
  );
}

function HistoryLoadMoreControl({
  isLoadingMore,
  onLoadMore,
}: Readonly<{
  isLoadingMore: boolean;
  onLoadMore: () => void;
}>) {
  const { colors } = useTheme();

  if (isLoadingMore) {
    return (
      <View
        accessible
        accessibilityLabel="Loading more history"
        accessibilityLiveRegion="polite"
        accessibilityRole="progressbar"
        style={{
          alignItems: 'center',
          justifyContent: 'center',
          minHeight: themeTokens.minimumTouchTarget,
        }}
      >
        <ActivityIndicator color={colors.primary} />
      </View>
    );
  }

  return (
    <ActionButton
      label="Load more"
      accessibilityHint="Loads older readings from your history."
      onPress={onLoadMore}
    />
  );
}

function LogTodayCallout() {
  const { colors } = useTheme();

  return (
    <View
      accessibilityLiveRegion="polite"
      style={{
        gap: 8,
        padding: themeTokens.spacing.section,
        borderWidth: 1,
        borderColor: colors.border,
        borderRadius: themeTokens.radius.card,
        borderCurve: 'continuous',
        backgroundColor: colors.surface,
      }}
    >
      <Text selectable style={{ color: colors.text, fontSize: 18, fontWeight: '700' }}>
        No reading logged today
      </Text>
      <Text selectable style={{ color: colors.mutedText, fontSize: 16, lineHeight: 24 }}>
        Start today’s reading whenever you’re ready.
      </Text>
      <ActionButton
        label="Log a reading"
        accessibilityHint="Opens the Log tab to record today’s reading."
        onPress={() => router.navigate('/(tabs)/log')}
        tone="accent"
      />
    </View>
  );
}

function HistoryDay({ day, onOpenDetails }: Readonly<{
  day: ReadingHistoryDay;
  onOpenDetails: (logIds: number[]) => void;
}>) {
  const { colors } = useTheme();

  return (
    <View style={{ gap: 12 }}>
      <Text accessibilityRole="header" selectable style={{ color: colors.text, fontSize: 19, fontWeight: '700' }}>
        {formatDate(day.dateRead)}
      </Text>
      {day.groups.map((group) => {
        const time = formatTime(group.loggedAt);
        const chapters = multiChapterCountLabel(group);

        return (
          <Pressable
            key={group.logIds.join('-')}
            accessibilityRole="button"
            accessibilityLabel={`Reading details for ${group.passage}, ${formatDate(group.dateRead)}`}
            accessibilityHint="Shows the individual chapters and notes for this reading."
            onPress={() => onOpenDetails(group.logIds)}
            style={({ pressed }) => ({
              gap: 8,
              minHeight: themeTokens.minimumTouchTarget,
              padding: themeTokens.spacing.section,
              borderRadius: themeTokens.radius.card,
              borderCurve: 'continuous',
              borderWidth: 1,
              borderColor: colors.border,
              backgroundColor: colors.surface,
              opacity: pressed ? 0.8 : 1,
            })}
          >
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
              <HistoryPassageHeading passage={group.passage} chapters={chapters} />
              <MaterialCommunityIcons
                accessible={false}
                importantForAccessibility="no"
                name="chevron-right"
                size={22}
                color={colors.mutedText}
              />
            </View>
            {group.notesText ? (
              <Text
                numberOfLines={2}
                ellipsizeMode="tail"
                style={{ color: colors.text, fontSize: 16, lineHeight: 24 }}
              >
                {group.notesText}
              </Text>
            ) : null}
            {time ? (
              <Text style={{ color: colors.mutedText, fontSize: 14 }}>
                Logged at {time}
              </Text>
            ) : null}
          </Pressable>
        );
      })}
    </View>
  );
}

export function ReadingHistory() {
  const { colors } = useTheme();
  const readTodayStatus = useReadTodayStatus();
  const history = useReadingHistory(readTodayStatus.refetch);
  const [selectedLogIds, setSelectedLogIds] = useState<number[] | null>(null);
  const [preservedSelection, setPreservedSelection] = useState<{
    group: ReadingHistoryGroup; loadedPageCount: number; active: boolean;
  } | null>(null);
  const [detailsNotice, setDetailsNotice] = useState<string | null>(null);
  const dismissDetailsNotice = useCallback(() => setDetailsNotice(null), []);
  const currentGroup = selectedLogIds === null ? null : history.days
    .flatMap((day) => day.groups)
    .find((group) => group.logIds.length === selectedLogIds.length
      && group.logIds.every((id) => selectedLogIds.includes(id))) ?? null;
  const fallbackGroup = preservedSelection !== null && history.hasNextPage
    && history.loadedPageCount < preservedSelection.loadedPageCount ? preservedSelection.group : null;
  const selectedGroup = preservedSelection?.active ? preservedSelection.group : currentGroup ?? fallbackGroup;

  if (selectedLogIds !== null && selectedGroup === null) {
    setPreservedSelection(null);
    setSelectedLogIds(null);
    setDetailsNotice('History changed. Open the reading details again to see the current chapters.');
  }

  function openDetails(logIds: number[]) {
    setDetailsNotice(null);
    setSelectedLogIds([...logIds]);
  }

  if (history.isInitialLoading) {
    return (
      <View accessibilityLiveRegion="polite" style={{ flex: 1, alignItems: 'center', justifyContent: 'center', gap: 12 }}>
        <ActivityIndicator accessibilityLabel="Loading reading history" color={colors.primary} />
        <Text selectable style={{ color: colors.mutedText, fontSize: 16 }}>Loading your reading history…</Text>
      </View>
    );
  }

  if (history.initialError && history.days.length === 0 && selectedGroup === null) {
    return (
      <View accessibilityLiveRegion="polite" style={{ flex: 1, justifyContent: 'center', gap: 16, padding: themeTokens.spacing.screen }}>
        <Text selectable style={{ color: colors.text, fontSize: 20, fontWeight: '700' }}>History is unavailable</Text>
        <Text selectable style={{ color: colors.mutedText, fontSize: 16, lineHeight: 24 }}>{history.initialError.message}</Text>
        <ActionButton
          label="Try again"
          accessibilityHint="Requests your reading history again."
          onPress={() => void history.retryInitial()}
        />
      </View>
    );
  }

  return (
    <>
      <ScrollView
        contentInsetAdjustmentBehavior="automatic"
        refreshControl={(
          <RefreshControl
            refreshing={history.isRefreshing}
            onRefresh={history.refresh}
            testID="history-refresh-control"
          />
        )}
        style={{ backgroundColor: colors.background }}
        contentContainerStyle={{ gap: 24, padding: themeTokens.spacing.screen }}
      >
        {history.refreshError ? (
          <Text
            accessibilityLiveRegion="polite"
            selectable
            style={{ color: colors.danger, fontSize: 16, lineHeight: 24 }}
          >
            History could not be refreshed. {history.refreshError.message}
          </Text>
        ) : null}
        {history.days.length > 0 && readTodayStatus.data?.has_read_today === false ? <LogTodayCallout /> : null}
        {history.days.length === 0 ? (
          <View accessibilityLiveRegion="polite" style={{ gap: 16, paddingTop: 48 }}>
            <Text selectable style={{ color: colors.text, fontSize: 22, fontWeight: '700' }}>Your history is waiting</Text>
            <Text selectable style={{ color: colors.mutedText, fontSize: 16, lineHeight: 24 }}>
              Log a reading to begin building your record here.
            </Text>
            <ActionButton
              label="Log a reading"
              accessibilityHint="Opens the Log tab to record a reading."
              onPress={() => router.push('/(tabs)/log')}
              tone="accent"
            />
          </View>
        ) : (
          <>
            {history.days.map((day) => (
              <HistoryDay key={day.dateRead} day={day} onOpenDetails={openDetails} />
            ))}
            {history.hasNextPage ? (
              <View accessibilityLiveRegion="polite" style={{ gap: 12 }}>
                {history.loadMoreError ? (
                  <Text selectable style={{ color: colors.danger, fontSize: 16 }}>{history.loadMoreError.message}</Text>
                ) : null}
                <HistoryLoadMoreControl
                  isLoadingMore={history.isLoadingMore}
                  onLoadMore={() => void history.loadMore()}
                />
              </View>
            ) : (
              <Text accessibilityLiveRegion="polite" selectable style={{ color: colors.mutedText, fontSize: 15, textAlign: 'center' }}>
                You have reached the beginning of your history.
              </Text>
            )}
          </>
        )}
      </ScrollView>
      {detailsNotice ? (
        <TransientNotice
          message={detailsNotice}
          duration={detailsNotice.includes('separate readings') ? 8000 : 5000}
          onDismiss={dismissDetailsNotice}
        />
      ) : null}
      {selectedGroup ? (
        <ReadingHistoryDetails
          group={selectedGroup}
          dateLabel={formatDate(selectedGroup.dateRead)}
          onClose={() => {
            setPreservedSelection(null);
            setSelectedLogIds(null);
          }}
          onPreserveDetailsChange={(active) => setPreservedSelection((current) => active ? {
            group: selectedGroup,
            loadedPageCount: Math.max(history.loadedPageCount, current?.loadedPageCount ?? 0),
            active: true,
          } : current && fallbackGroup ? { ...current, active: false } : null)}
          onNoteSaved={async () => { await history.refreshAfterMutation(preservedSelection?.loadedPageCount); }}
          onRecordsRemoved={async (recordIds) => {
            const days = await history.refreshAfterMutation(preservedSelection?.loadedPageCount);
            const remainingIds = selectedGroup.logIds.filter((id) => !recordIds.includes(id));
            const groups = days.flatMap((day) => day.groups)
              .filter((group) => group.logIds.some((id) => remainingIds.includes(id)));
            const remainingGroup = groups.length === 1 && groups[0].logIds.length === remainingIds.length
              && groups[0].logIds.every((id) => remainingIds.includes(id)) ? groups[0] : null;
            setSelectedLogIds(remainingGroup?.logIds ?? null);
            setPreservedSelection(null);
            if (!remainingGroup) {
              setDetailsNotice(readingRemovalNotice(recordIds.length, groups.length > 1));
            }
          }}
        />
      ) : null}
    </>
  );
}
