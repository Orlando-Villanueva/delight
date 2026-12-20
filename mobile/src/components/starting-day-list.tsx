import { MaterialCommunityIcons } from '@expo/vector-icons';
import { memo, useCallback, useMemo, useRef, useState } from 'react';
import {
  FlatList, Keyboard, KeyboardAvoidingView, type ListRenderItemInfo, Modal, Platform, Pressable, Text, TextInput, View,
} from 'react-native';
import { SafeAreaProvider, useSafeAreaInsets } from 'react-native-safe-area-context';

import type { StartDay } from '@/api/plans';
import { searchStartDays } from '@/features/plans/search-start-days';
import { themeTokens } from '@/theme/tokens';
import { useTheme } from '@/theme/use-theme';

type DayRowProps = {
  item: StartDay;
  checked: boolean;
  last: boolean;
  disabled: boolean;
  onSelect: (day: number) => void;
};

const DayRow = memo(function DayRow({ item, checked, last, disabled, onSelect }: DayRowProps) {
  const { colors } = useTheme();
  return (
    <Pressable
      accessibilityRole="radio"
      disabled={disabled}
      accessibilityLabel={`Day ${item.day}, ${item.label}`}
      aria-checked={checked}
      android_ripple={{ color: colors.border }}
      onPress={() => onSelect(item.day)}
      style={({ pressed }) => ({
        flexDirection: 'row',
        alignItems: 'center',
        gap: 12,
        paddingVertical: 14,
        paddingHorizontal: 12,
        minHeight: themeTokens.minimumTouchTarget,
        borderBottomWidth: last ? 0 : 1,
        borderBottomColor: colors.border,
        backgroundColor: checked || pressed ? colors.primarySubtle : colors.surface,
      })}
    >
      <View style={{ flex: 1, gap: 4 }}>
        <Text style={{ color: checked ? colors.primary : colors.text, fontSize: 17, fontWeight: '700' }}>
          Day {item.day}
        </Text>
        <Text style={{ color: colors.text, fontSize: 16 }}>{item.label}</Text>
      </View>
      <MaterialCommunityIcons
        accessible={false}
        name={checked ? 'check-circle' : 'circle-outline'}
        color={checked ? colors.primary : colors.mutedText}
        size={24}
      />
    </Pressable>
  );
});

type StartingDayListProps = {
  days: StartDay[];
  selected: StartDay;
  disabled: boolean;
  onConfirm: (day: number) => void;
  onCancel: () => void;
};

const keyForDay = (item: StartDay) => String(item.day);

export function StartingDayList(props: Readonly<StartingDayListProps>) {
  return (
    <Modal
      testID="starting-day-modal"
      visible
      animationType="slide"
      statusBarTranslucent={Platform.OS === 'android'}
      navigationBarTranslucent={Platform.OS === 'android'}
      onRequestClose={props.onCancel}
      accessibilityViewIsModal
    >
      {/* The Android dialog has its own window and system-bar insets. */}
      <SafeAreaProvider testID="starting-day-safe-area">
        <StartingDayContent {...props} />
      </SafeAreaProvider>
    </Modal>
  );
}

function StartingDayContent({
  days, selected, disabled, onConfirm, onCancel,
}: Readonly<StartingDayListProps>) {
  const { colors } = useTheme();
  const [query, setQuery] = useState('');
  const [draft, setDraft] = useState(selected.day);
  if (!days.some((item) => item.day === draft)) setDraft(selected.day);
  const results = useMemo(() => searchStartDays(days, query), [days, query]);
  const list = useRef<FlatList<StartDay>>(null);
  const insets = useSafeAreaInsets();
  const inset = themeTokens.spacing.screen;
  const restoring = useRef(selected.day !== days[0]?.day);

  // A virtualized list cannot jump beyond its measured rows. Advance through measured
  // batches until the actual target layout is available, including wrapped passages.
  function restoreSelection() {
    if (!restoring.current) return;
    const index = days.findIndex((item) => item.day === selected.day);
    if (index < 0 || !list.current) return;
    restoring.current = false;
    list.current.scrollToIndex({ index, animated: false, viewPosition: 0.4 });
  }

  function search(value: string) {
    restoring.current = false;
    setQuery(value);
    list.current?.scrollToOffset({ offset: 0, animated: false });
  }

  const select = useCallback((day: number) => {
    restoring.current = false;
    setDraft(day);
    Keyboard.dismiss();
  }, []);

  const renderDay = useCallback(({ item, index }: ListRenderItemInfo<StartDay>) => (
    <DayRow
      item={item}
      checked={item.day === draft}
      last={index === results.length - 1}
      disabled={disabled}
      onSelect={select}
    />
  ), [disabled, draft, results.length, select]);

  return (
    <KeyboardAvoidingView
      behavior={Platform.OS === 'ios' ? 'padding' : undefined}
      style={{ flex: 1, backgroundColor: colors.background }}
    >
      <View testID="starting-day-content" style={{
        flex: 1,
        gap: 12,
        paddingLeft: inset + insets.left,
        paddingRight: inset + insets.right,
        paddingTop: insets.top + 8,
        paddingBottom: Platform.OS === 'android' ? insets.bottom + 12 : Math.max(12, insets.bottom),
      }}>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
          <Text accessibilityRole="header" style={{ flex: 1, color: colors.text, fontSize: 22, fontWeight: '700' }}>
            Starting day
          </Text>
          <Pressable
            accessibilityRole="button"
            accessibilityHint="Discard changes to the starting day"
            onPress={onCancel}
            style={{ minHeight: 48, justifyContent: 'center' }}
          >
            <Text style={{ fontSize: 16, fontWeight: '600', color: colors.primary }}>Cancel</Text>
          </Pressable>
        </View>
        <View style={{
          flexDirection: 'row',
          alignItems: 'center',
          gap: 8,
          paddingLeft: 12,
          backgroundColor: colors.input,
          borderColor: colors.mutedText,
          borderWidth: 1,
          borderRadius: themeTokens.radius.control,
        }}>
          <MaterialCommunityIcons accessible={false} name="magnify" size={22} color={colors.mutedText} />
          <TextInput
            accessibilityLabel="Search by day or passage"
            placeholder="Day or passage"
            placeholderTextColor={colors.mutedText}
            autoCapitalize="none"
            autoCorrect={false}
            returnKeyType="search"
            value={query}
            onChangeText={search}
            style={{ flex: 1, minHeight: 48, paddingVertical: 10, color: colors.text, fontSize: 16 }}
          />
          {query.length > 0 && (
            <Pressable
              accessibilityRole="button"
              accessibilityLabel="Clear search"
              onPress={() => search('')}
              style={{ minWidth: 48, minHeight: 48, alignItems: 'center', justifyContent: 'center' }}
            >
              <MaterialCommunityIcons accessible={false} name="close-circle" size={22} color={colors.mutedText} />
            </Pressable>
          )}
        </View>
        <FlatList
          ref={list}
          data={results}
          keyExtractor={keyForDay}
          renderItem={renderDay}
          onScrollBeginDrag={() => { restoring.current = false; }}
          windowSize={5}
          maxToRenderPerBatch={24}
          updateCellsBatchingPeriod={16}
          onContentSizeChange={() => {
            // Wait for the cells' layout events from the same batch.
            if (restoring.current) requestAnimationFrame(restoreSelection);
          }}
          onScrollToIndexFailed={({ index, averageItemLength }) => {
            restoring.current = true;
            list.current?.scrollToOffset({ offset: index * averageItemLength, animated: false });
          }}
          keyboardShouldPersistTaps="handled"
          keyboardDismissMode="on-drag"
          style={{ flex: 1 }}
          contentContainerStyle={results.length ? {
            borderRadius: themeTokens.radius.card,
            overflow: 'hidden',
            borderWidth: 1,
            borderColor: colors.border,
          } : undefined}
          ListEmptyComponent={
            <Text accessibilityLiveRegion="polite" style={{ fontSize: 16, color: colors.text }}>
              No matching days. Try a day number, book or chapter.
            </Text>
          }
        />
        <Pressable
          accessibilityRole="button"
          disabled={disabled}
          onPress={() => onConfirm(draft)}
          style={({ pressed }) => ({
            backgroundColor: colors.primary,
            borderRadius: themeTokens.radius.control,
            alignItems: 'center',
            justifyContent: 'center',
            minHeight: 48,
            padding: 12,
            opacity: pressed || disabled ? 0.65 : 1,
          })}
        >
          <Text
            accessibilityLiveRegion="polite"
            style={{ fontSize: 16, fontWeight: '600', color: colors.primaryContrast }}
          >
            Use day {draft}
          </Text>
        </Pressable>
      </View>
    </KeyboardAvoidingView>
  );
}
