import { MaterialCommunityIcons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { type ReactElement, useState } from 'react';
import {
  ActivityIndicator, Alert, Pressable, RefreshControl, type RefreshControlProps, ScrollView, Text, View,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { ApiError } from '@/api/api-error';
import type { Plan, PlanAction } from '@/api/plans';
import { StartingDayList } from '@/components/starting-day-list';
import { TransientNotice } from '@/components/transient-notice';
import { usePlans } from '@/hooks/use-plans';
import { themeTokens } from '@/theme/tokens';
import { useTheme } from '@/theme/use-theme';

const gap = themeTokens.spacing.section;
const inset = themeTokens.spacing.screen;
const contentStyle = { padding: inset, gap, paddingBottom: inset * 2 };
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
        borderWidth: primary ? 0 : 1,
        borderColor: colors.primary,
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
          accessibilityHint={plan.subscription?.active ? 'Return to Today' : 'View plan details'}
          onPress={() => {
            if (plan.subscription?.active) return router.dismissTo('/plans');
            router.push({ pathname: '/plans/details', params: { slug: plan.slug } });
          }}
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

type DetailsProps = PlanProps & {
  saving: boolean;
  active?: Plan;
  feedback: ReactElement;
  refreshControl: ReactElement<RefreshControlProps>;
};

function Details({ plan, active, busy, saving, save, feedback, refreshControl }: DetailsProps) {
  const { colors } = useTheme();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const [choosing, setChoosing] = useState(false);
  const [chosenDay, setChosenDay] = useState<number>();
  const choice = plan.start_days.find((item) => item.day === chosenDay);
  if (chosenDay !== undefined && !choice) setChosenDay(undefined);
  const selected = plan.subscription ? undefined : choice ?? plan.start_days[0];
  if (!selected && choosing) setChoosing(false);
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

  const intro = (
    <View style={{ gap: 8 }}>
      <Heading title={plan.name} />
      <Text style={{ color: colors.mutedText, fontSize: 16 }}>{plan.days_count} days · {plan.description}</Text>
    </View>
  );

  if (selected) {
    return (
      <>
        <ScrollView
          testID="plans-scroll"
          contentContainerStyle={{
            ...contentStyle,
            paddingLeft: inset + insets.left,
            paddingRight: inset + insets.right,
          }}
          refreshControl={refreshControl}
        >
          {feedback}
          {intro}
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={`Choose starting day, Day ${selected.day}, ${selected.label}`}
            disabled={saving}
            android_ripple={{ color: colors.border }}
            onPress={() => setChoosing(true)}
            style={({ pressed }) => ({
              flexDirection: 'row',
              alignItems: 'center',
              gap: 12,
              padding: gap,
              borderRadius: themeTokens.radius.card,
              borderColor: colors.primary,
              borderWidth: 1,
              backgroundColor: pressed ? colors.primarySubtle : colors.surface,
            })}
          >
            <View style={{ flex: 1, gap: 4 }}>
              <Text style={{ color: colors.primary, fontSize: 16, fontWeight: '600' }}>Starting day</Text>
              <Text style={{ color: colors.text, fontSize: 19, fontWeight: '700' }}>Day {selected.day}</Text>
              <Text style={{ color: colors.text, fontSize: 16 }}>{selected.label}</Text>
            </View>
            <MaterialCommunityIcons accessible={false} name="chevron-right" size={24} color={colors.primary} />
          </Pressable>
          <Text style={{ color: colors.mutedText, fontSize: 16 }}>
            Only days from your starting day onward count toward progress.
          </Text>
          <Action primary label="Start plan" onPress={begin} disabled={busy} />
        </ScrollView>
        {choosing && (
          <StartingDayList
            days={plan.start_days}
            selected={selected}
            disabled={saving}
            onCancel={() => setChoosing(false)}
            onConfirm={(day) => {
              setChosenDay(day);
              setChoosing(false);
            }}
          />
        )}
      </>
    );
  }

  return (
    <ScrollView testID="plans-scroll" contentContainerStyle={contentStyle} refreshControl={refreshControl}>
      {feedback}
      {intro}
      <Progress plan={plan} />
      {sub && (
        <Text style={{ color: colors.text, fontSize: 18 }}>
          {sub.complete ? 'Plan complete' : `Day ${sub.day} · ${sub.active ? 'Active' : 'Paused'}`}
        </Text>
      )}
      {sub ? (
        <Action primary label={sub.active ? 'Return to Today' : 'Resume plan'} onPress={begin} disabled={busy} />
      ) : <Text style={{ color: colors.mutedText }}>No readings available yet.</Text>}
    </ScrollView>
  );
}

function PassageRow({ passage, checked, link, busy, saving, checking, onPress }: {
  passage: string;
  checked: boolean;
  link: boolean;
  checking: boolean;
  saving: boolean;
  busy: boolean;
  onPress: () => void;
}) {
  const { colors } = useTheme();
  const background = checked ? colors.successSubtle : colors.surface;
  const pending = checking || saving;
  const rowColor = pending ? colors.primarySubtle : background;
  const status = checking ? 'Checking progress' : 'Saving';
  const hint = link ? 'Link today’s reading' : 'Mark as read';
  return (
    <Pressable
      accessibilityRole="checkbox"
      accessibilityLabel={pending ? `${status} ${passage}` : passage}
      accessibilityLiveRegion="polite"
      aria-busy={pending}
      android_ripple={{ color: colors.border }}
      accessibilityHint={checked || pending ? undefined : hint}
      aria-checked={checked}
      disabled={checked || busy}
      onPress={checked ? undefined : onPress}
      style={({ pressed }) => ({
        flexDirection: 'row',
        alignItems: 'center',
        gap: 12,
        minHeight: 56,
        paddingVertical: 12,
        paddingHorizontal: gap,
        backgroundColor: pressed ? colors.border : rowColor,
      })}
    >
      {pending ? (
        <ActivityIndicator accessible={false} color={colors.primary} style={{ width: 26 }} />
      ) : (
        <MaterialCommunityIcons
          accessible={false}
          name={checked ? 'check-circle' : 'circle-outline'}
          color={checked ? colors.success : colors.mutedText}
          size={26}
        />
      )}
      <View style={{ flex: 1, gap: 2 }}>
        <Text style={{ color: colors.text, fontSize: 18 }}>{passage}</Text>
        {link && <Text style={{ color: colors.mutedText }}>Link today’s reading</Text>}
      </View>
    </Pressable>
  );
}

function leavePlanCopy() {
  if (Intl.DateTimeFormat().resolvedOptions().locale.split('-')[0] === 'fr') {
    return {
      label: 'Quitter le plan',
      title: 'Quitter ce plan ?',
      message: 'La progression de ce plan sera supprimée. Votre historique de lecture sera conservé.',
      cancel: 'Garder le plan',
      success: 'Vous avez quitté le plan.',
      error:
        'Impossible de confirmer que vous avez quitté le plan. Vérifiez votre plan avant de réessayer.',
    };
  }
  return {
    label: 'Leave plan',
    title: 'Leave this plan?',
    message: 'Your plan progress will be removed. Reading history will remain.',
    cancel: 'Keep plan',
    success: 'You left the plan.',
    error: 'Could not confirm you left the plan. Check your plan before trying again.',
  };
}

function Today({ plan, save, busy, date, pending, checking }: PlanProps & {
  date: string;
  pending?: PlanAction;
  checking: PlanAction | null;
}) {
  const { colors } = useTheme();
  const router = useRouter();
  const sub = plan.subscription;
  if (!sub) return null;
  const copy = leavePlanCopy();
  function confirmLeave() {
    Alert.alert(copy.title, copy.message, [
      { text: copy.cancel, style: 'cancel' },
      { text: copy.label, style: 'destructive', onPress: () => save(plan.slug, { action: 'leave' }) },
    ], { cancelable: true });
  }

  const chapters = sub.reading?.chapters ?? [];
  const unit = chapters.length === 1 ? 'chapter' : 'chapters';
  const remaining = sub.complete ? [] : chapters.filter((chapter) => !chapter.completed);
  const chapterCount = `${chapters.length - remaining.length} of ${chapters.length} ${unit} complete`;
  const log = pending?.action === 'log' && pending.day === sub.day ? pending : undefined;
  const savingDay = log !== undefined && !log.chapter_key;
  const split = {
    flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', columnGap: 8,
  } as const;

  return (
    <>
      <View style={{ gap: 8 }}>
        <View style={split}>
          <Text style={{ color: colors.mutedText, fontSize: 16 }}>Today · {date}</Text>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Browse plans"
            onPress={() => router.push('/plans/catalog')}
            style={({ pressed }) => ({
              flexDirection: 'row', alignItems: 'center', minHeight: 48, opacity: pressed ? 0.65 : 1,
            })}
          >
            <Text style={{ color: colors.primary, fontSize: 16, fontWeight: '600' }}>Browse plans</Text>
            <MaterialCommunityIcons accessible={false} name="chevron-right" color={colors.primary} size={22} />
          </Pressable>
        </View>
        <View style={split}>
          <Heading title={plan.name} />
          <Pressable
            accessibilityRole="button"
            disabled={busy}
            onPress={confirmLeave}
            style={({ pressed }) => ({
              minHeight: 48, justifyContent: 'center', opacity: pressed || busy ? 0.65 : 1,
            })}
          >
            <Text style={{ color: colors.mutedText, fontSize: 16, textDecorationLine: 'underline' }}>
              {copy.label}
            </Text>
          </Pressable>
        </View>
        <Progress plan={plan} />
      </View>
      {sub.complete && sub.tracked_days > 0 && <Heading title="Plan complete" />}
      {!chapters.length ? <Text style={{ color: colors.text }}>No passages available.</Text> : (
        <>
          <View style={{ gap: 12, paddingTop: 8 }}>
            <View style={split}>
              <Heading title={`Day ${sub.day}`} />
              <Text accessibilityLiveRegion="polite" style={{ color: colors.mutedText, fontSize: 15 }}>
                {checking ? 'Checking progress…' : chapterCount}
              </Text>
            </View>
            <View style={{
              borderRadius: themeTokens.radius.card,
              overflow: 'hidden',
              borderWidth: 1,
              borderColor: colors.border,
              backgroundColor: colors.border,
              gap: 1,
            }}>
              {chapters.map((chapter) => (
                <PassageRow
                  key={chapter.key}
                  passage={`${chapter.book_name} ${chapter.chapter}`}
                  checked={chapter.completed || sub.complete}
                  link={chapter.logged_today && !chapter.completed && !sub.complete}
                  busy={busy}
                  checking={checking?.action === 'log' && checking.chapter_key === chapter.key}
                  saving={!chapter.completed && log?.chapter_key === chapter.key}
                  onPress={() => void save(plan.slug, { action: 'log', day: sub.day, chapter_key: chapter.key })}
                />
              ))}
            </View>
          </View>
          {remaining.some((chapter) => chapter.logged_today) && (
            <Action
              label="Apply matching readings from today"
              disabled={busy}
              onPress={() => void save(plan.slug, { action: 'apply', day: sub.day })}
            />
          )}
          {remaining.length > 0 && (
            <>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel={savingDay ? 'Saving day' : 'Complete day'}
                accessibilityLiveRegion="polite"
                aria-busy={savingDay}
                accessibilityHint="Mark all remaining passages read"
                disabled={busy}
                onPress={() => void save(plan.slug, { action: 'log', day: sub.day })}
                style={({ pressed }) => ({
                  flexDirection: 'row',
                  alignItems: 'center',
                  justifyContent: 'center',
                  gap: 8,
                  backgroundColor: colors.accentAction,
                  borderRadius: themeTokens.radius.card,
                  minHeight: 52,
                  padding: 12,
                  opacity: pressed || busy ? 0.65 : 1,
                })}
              >
                <MaterialCommunityIcons
                  accessible={false}
                  name="check-all"
                  color={colors.accentActionContrast}
                  size={24}
                />
                <Text style={{ color: colors.accentActionContrast, fontSize: 17, fontWeight: '700', flexShrink: 1 }}>
                  {savingDay ? 'Saving…' : 'Complete day'}
                </Text>
              </Pressable>
              <Text style={{ color: colors.mutedText, fontSize: 15 }}>
                This is your first unfinished day. If you miss a day, pick up here.
              </Text>
            </>
          )}
        </>
      )}
    </>
  );
}

export function PlansScreen({ catalog, slug }: { catalog?: boolean; slug?: string }) {
  const { colors } = useTheme();
  const { query, mutation, save, busy, retry, notice, dismissNotice, checking, changed } = usePlans();
  const pending = mutation.isPending ? mutation.variables?.body : undefined;
  const state = query.data;
  const active = state?.plans.find((plan) => plan.subscription?.active);
  const detail = state?.plans.find((plan) => plan.slug === slug);
  const leaving = mutation.variables?.body.action === 'leave';
  const failureMessage = leaving
    ? leavePlanCopy().error
    : 'Could not confirm the change. Check progress before trying again.';
  const stale = changed || (mutation.error instanceof ApiError && mutation.error.status === 409);

  function content() {
    if (query.isError) return <Action label="Could not load plans. Retry" onPress={retry} />;
    if (!state) return <ActivityIndicator accessibilityLiveRegion="polite" accessibilityLabel="Loading plans" />;
    if (slug) return <Heading title="This plan is no longer available." />;
    if (catalog || !active) return <Catalog plans={state.plans} />;
    return (
      <Today
        plan={active}
        date={state.date}
        busy={mutation.isPending || !!checking}
        checking={checking}
        save={save}
        pending={mutation.variables?.slug === active.slug ? pending : undefined}
      />
    );
  }

  const refreshControl = (
    <RefreshControl
      enabled={!mutation.isPending && !checking}
      refreshing={query.isRefetching && !mutation.isPending && !checking}
      onRefresh={retry}
    />
  );
  const feedback = (
    <>
      {query.isError && detail && <Action label="Could not load plans. Retry" onPress={retry} />}
      {pending && pending.action !== 'log' && (
        <Text accessibilityLiveRegion="polite" style={{ color: colors.text }}>Saving…</Text>
      )}
      {!checking && (changed || mutation.isError) && (
        <Text accessibilityRole="alert" accessibilityLiveRegion="polite" style={{ color: colors.danger }}>
          {stale
            ? 'Your plan changed. Review the latest progress.'
            : failureMessage}
        </Text>
      )}
    </>
  );

  if (detail) {
    return (
      <Details
        key={`${detail.slug}:${detail.subscription?.id ?? 'new'}`}
        plan={detail}
        active={active}
        busy={busy || query.isError}
        saving={mutation.isPending}
        save={save}
        feedback={feedback}
        refreshControl={refreshControl}
      />
    );
  }

  return (
    <>
      <ScrollView testID="plans-scroll" contentContainerStyle={contentStyle} refreshControl={refreshControl}>
        {feedback}
        {content()}
      </ScrollView>
      {notice && !query.isError && (
        <TransientNotice
          key={mutation.submittedAt}
          message={leaving ? leavePlanCopy().success : 'Progress saved'}
          bottom={8}
          onDismiss={dismissNotice}
        />
      )}
    </>
  );
}
