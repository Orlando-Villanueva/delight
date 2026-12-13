import { useRouter } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, Alert, FlatList, Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';

import { ApiError } from '@/api/api-error';
import type { Plan, PlanAction } from '@/api/plans';
import { BottomSheet } from '@/components/bottom-sheet';
import { usePlans } from '@/hooks/use-plans';
import { themeTokens } from '@/theme/tokens';
import { useTheme } from '@/theme/use-theme';

const gap = themeTokens.spacing.section;
const inset = themeTokens.spacing.screen;
type Save = (slug: string, action: PlanAction) => void;

function Action({ label, onPress, disabled = false, primary = false }: {
  label: string;
  onPress: () => void;
  disabled?: boolean;
  primary?: boolean;
}) {
  const { colors } = useTheme();
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ disabled }}
      disabled={disabled}
      onPress={onPress}
      style={({ pressed }) => ({
        backgroundColor: primary ? colors.primary : colors.primarySubtle,
        minHeight: 48,
        justifyContent: 'center',
        padding: 12,
        borderRadius: themeTokens.radius.control,
        opacity: pressed || disabled ? 0.65 : 1,
      })}
    >
      <Text style={{
        textAlign: 'center',
        fontSize: 16,
        fontWeight: '600',
        color: primary ? colors.primaryContrast : colors.primary,
      }}>
        {label}
      </Text>
    </Pressable>
  );
}

function Heading({ title }: { title: string }) {
  const { colors } = useTheme();
  return (
    <Text accessibilityRole="header" style={{ fontSize: 24, fontWeight: '700', color: colors.text }}>
      {title}
    </Text>
  );
}

function Progress({ plan }: { plan: Plan }) {
  const { colors } = useTheme();
  const sub = plan.subscription;
  if (!sub) return null;
  return (
    <View style={{ gap: 8 }}>
      <Text style={{ color: colors.mutedText, fontSize: 16 }}>
        {sub.completed_days} of {sub.tracked_days} tracked days complete · {sub.progress}%
      </Text>
      <View style={{ backgroundColor: colors.border, height: 6, borderRadius: 3 }}>
        <View style={{ backgroundColor: colors.success, width: `${sub.progress}%`, height: 6, borderRadius: 3 }} />
      </View>
    </View>
  );
}

function Catalog({ plans }: { plans: Plan[] }) {
  const { colors } = useTheme();
  const router = useRouter();
  if (!plans.length) return <Heading title="No plans available for your Bible collection." />;
  return (
    <>
      <Heading title="Choose a reading plan" />
      {plans.map((plan) => (
        <Pressable
          key={plan.slug}
          accessibilityRole="button"
          accessibilityHint="View plan details"
          onPress={() => router.push({ pathname: '/plans/details', params: { slug: plan.slug } })}
          style={({ pressed }) => ({
            backgroundColor: pressed ? colors.primarySubtle : colors.surface,
            borderRadius: themeTokens.radius.card,
            gap: 8,
            padding: gap,
            borderWidth: 1,
            borderColor: colors.border,
          })}
        >
          <Text style={{ color: colors.primary, fontWeight: '600' }}>
            {plan.days_count} days {plan.subscription && (plan.subscription.active ? '· Active' : '· Paused')}
          </Text>
          <Text style={{ color: colors.text, fontSize: 20, fontWeight: '700' }}>{plan.name}</Text>
          <Text style={{ color: colors.mutedText, fontSize: 16 }}>{plan.description}</Text>
          <Progress plan={plan} />
        </Pressable>
      ))}
    </>
  );
}

type PlanProps = { plan: Plan; busy: boolean; save: Save };

function Details({ plan, active, busy, save }: PlanProps & { active?: Plan }) {
  const { colors } = useTheme();
  const router = useRouter();
  const [choosing, setChoosing] = useState(false);
  const [chosenDay, setChosenDay] = useState<number>();
  const choice = plan.start_days.find((item) => item.day === chosenDay);
  if (chosenDay !== undefined && !choice) setChosenDay(undefined);
  const selected = plan.subscription ? undefined : choice ?? plan.start_days[0];
  const sub = plan.subscription;

  function begin() {
    if (sub?.active) return router.dismissAll();
    if (!sub && !selected) return;
    const action: PlanAction = selected ? { action: 'start', start_day: selected.day } : { action: 'resume' };
    if (!active) return save(plan.slug, action);
    Alert.alert('Switch plans?', `This pauses ${active.name}. Your progress is saved.`, [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Switch plans', onPress: () => save(plan.slug, action) },
    ]);
  }

  return (
    <>
      <Heading title={plan.name} />
      <Text style={{ color: colors.mutedText, fontSize: 16 }}>{plan.days_count} days · {plan.description}</Text>
      <Progress plan={plan} />
      {sub && (
        <Text style={{ color: colors.text, fontSize: 18 }}>
          {sub.complete ? 'Plan complete' : `Day ${sub.day} · ${sub.active ? 'Active' : 'Paused'}`}
        </Text>
      )}
      {selected && (
        <>
          <Text style={{ color: colors.text, fontSize: 18 }}>Start on day {selected.day} · {selected.label}</Text>
          <Action label="Choose starting day" onPress={() => setChoosing(true)} disabled={busy} />
          <Text style={{ color: colors.mutedText, fontSize: 16 }}>
            Only days from your starting day onward count toward progress.
          </Text>
          <BottomSheet
            visible={choosing}
            title="Starting day"
            closeAccessibilityLabel="Close starting days"
            closeAccessibilityHint="Keep the current starting day"
            dismissAccessibilityLabel="Dismiss starting days"
            dismissAccessibilityHint="Keep the current starting day"
            onClose={() => setChoosing(false)}
            maxHeight="80%"
          >
            <FlatList
              data={plan.start_days}
              keyExtractor={(item) => String(item.day)}
              contentContainerStyle={{ gap: 8, padding: gap }}
              renderItem={({ item }) => (
                <Action
                  label={`Day ${item.day} · ${item.label}`}
                  primary={item.day === selected.day}
                  onPress={() => { setChosenDay(item.day); setChoosing(false); }}
                />
              )}
            />
          </BottomSheet>
        </>
      )}
      {sub || selected ? (
        <Action
          primary
          label={sub ? (sub.active ? 'Return to Today' : 'Resume plan') : 'Start plan'}
          onPress={begin}
          disabled={busy}
        />
      ) : <Text style={{ color: colors.mutedText }}>No readings available yet.</Text>}
    </>
  );
}

function Today({ plan, save, busy, date }: PlanProps & { date: string }) {
  const { colors } = useTheme();
  const router = useRouter();
  const sub = plan.subscription;
  if (!sub) return null;
  const chapters = sub.reading?.chapters ?? [];
  return (
    <>
      <Text style={{ color: colors.primary, fontWeight: '700', fontSize: 16 }}>Today · {date}</Text>
      <Heading title={plan.name} />
      <Progress plan={plan} />
      {sub.complete && sub.tracked_days > 0 && <Heading title="Plan complete" />}
      {!chapters.length ? <Text style={{ color: colors.text }}>No passages available.</Text> : (
        <View style={{ backgroundColor: colors.surface, gap: 12, padding: gap, borderRadius: themeTokens.radius.card }}>
          <Heading title={`Day ${sub.day}`} />
          {!sub.complete && (
            <Text style={{ color: colors.mutedText, fontSize: 16 }}>
              This is your first unfinished day. If you miss a day, pick up here.
            </Text>
          )}
          {chapters.map((chapter) => {
            const passage = `${chapter.book_name} ${chapter.chapter}`;
            if (chapter.completed || sub.complete) {
              return <Text key={chapter.key} style={{ color: colors.success, fontSize: 18 }}>{passage} · Read</Text>;
            }
            return (
              <Action
                key={chapter.key}
                disabled={busy}
                label={chapter.logged_today ? `Link ${passage} from today` : `Mark ${passage} read`}
                onPress={() => save(plan.slug, { action: 'log', day: sub.day, chapter_key: chapter.key })}
              />
            );
          })}
          {!sub.complete && chapters.some((chapter) => chapter.logged_today) && (
            <Action
              label="Apply matching readings from today"
              disabled={busy}
              onPress={() => save(plan.slug, { action: 'apply', day: sub.day })}
            />
          )}
          {!sub.complete && chapters.length > 1 && (
            <Action
              primary
              label="Mark all remaining passages read"
              disabled={busy}
              onPress={() => save(plan.slug, { action: 'log', day: sub.day })}
            />
          )}
        </View>
      )}
      <Action label="Browse plans" onPress={() => router.push('/plans/catalog')} />
    </>
  );
}

export function PlansScreen({ catalog, slug }: { catalog?: boolean; slug?: string }) {
  const { colors } = useTheme();
  const { query, mutation, save, busy } = usePlans();
  const state = query.data;
  const active = state?.plans.find((plan) => plan.subscription?.active);
  const detail = state?.plans.find((plan) => plan.slug === slug);
  const stale = mutation.error instanceof ApiError && mutation.error.status === 409;
  const retry = () => { mutation.reset(); void query.refetch(); };

  function content() {
    if (query.isError) return <Action label="Could not load plans. Retry" onPress={retry} />;
    if (!state) return <ActivityIndicator accessibilityLiveRegion="polite" accessibilityLabel="Loading plans" />;
    if (slug) {
      return detail
        ? <Details key={`${detail.slug}:${detail.subscription?.id ?? 'new'}`} plan={detail} active={active} busy={busy} save={save} />
        : <Heading title="This plan is no longer available." />;
    }
    if (catalog || !active) return <Catalog plans={state.plans} />;
    return <Today plan={active} date={state.date} busy={busy} save={save} />;
  }

  return (
    <ScrollView
      contentContainerStyle={{ padding: inset, gap, paddingBottom: inset * 2 }}
      refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={retry} />}
    >
      {mutation.isPending && <Text accessibilityLiveRegion="polite" style={{ color: colors.text }}>Saving…</Text>}
      {mutation.isSuccess && (
        <Text accessibilityLiveRegion="polite" style={{ color: colors.success }}>Progress saved</Text>
      )}
      {mutation.isError && (
        <Text accessibilityRole="alert" accessibilityLiveRegion="polite" style={{ color: colors.danger }}>
          {stale
            ? 'Your plan changed. Review the latest progress.'
            : 'Could not confirm the change. Check progress before trying again.'}
        </Text>
      )}
      {content()}
    </ScrollView>
  );
}
