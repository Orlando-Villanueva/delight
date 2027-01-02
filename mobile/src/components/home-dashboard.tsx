import { MaterialCommunityIcons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import {
  ActivityIndicator,
  Pressable,
  RefreshControl,
  ScrollView,
  Text,
  View,
} from 'react-native';

import { type HomeDashboardData } from '@/api/bootstrap';
import { HomeReadingCards } from '@/components/home-reading-cards';
import { TransientNotice } from '@/components/transient-notice';
import { useHomeReading } from '@/hooks/use-home-reading';
import { useBootstrap } from '@/hooks/use-bootstrap';
import { themeTokens } from '@/theme/tokens';
import { useTheme } from '@/theme/use-theme';

function formatDate(date: string, french: boolean): string {
  const [year, month, day] = date.split('-').map(Number);
  return new Intl.DateTimeFormat(french ? 'fr-CA' : 'en-CA', {
    weekday: 'long', month: 'long', day: 'numeric',
  }).format(new Date(year, month - 1, day, 12));
}

function ReadingRhythm({ data, french }: Readonly<{ data: HomeDashboardData; french: boolean }>) {
  const { colors } = useTheme();
  const days = (count: number) => count + ' ' + (french ? 'jour' : 'day') + (count === 1 ? '' : 's');
  const stats = [
    { label: french ? 'Série actuelle' : 'Current streak', count: data.current_streak },
    { label: french ? 'Record' : 'Personal best', count: data.longest_streak },
  ];
  return (
    <View style={{ padding: 18, gap: 16, backgroundColor: colors.surface, borderWidth: 1,
      borderColor: colors.border, borderRadius: themeTokens.radius.card }}>
      <Text accessibilityRole="header" style={{ fontSize: 19, fontWeight: '700', color: colors.text }}>
        {french ? 'Rythme de lecture' : 'Reading rhythm'}
      </Text>
      <View style={{ flexDirection: 'row', gap: 12, flexWrap: 'wrap' }}>
        {stats.map(({ label, count }) => (
          <View key={label} accessible accessibilityLabel={label + ': ' + days(count)}
            style={{ flexGrow: 1, flexBasis: '43%', gap: 4 }}>
            <Text style={{ fontSize: 24, fontWeight: '700', color: colors.text }}>{days(count)}</Text>
            <Text style={{ color: colors.mutedText }}>{label}</Text>
          </View>
        ))}
      </View>
      <Text style={{ color: colors.mutedText }}>{french ? '14 derniers jours' : 'Last 14 days'}</Text>
      <View style={{ flexDirection: 'row', gap: 4 }}>
        {data.activity.slice(-14).map(({ date, count }) => {
          const today = date === data.today;
          const status = count ? (french ? 'Lu' : 'Read') : (french ? 'Aucune lecture' : 'No reading');
          return (
            <View key={date} accessible
              accessibilityLabel={formatDate(date, french) + ': ' + status + (today ? (french ? '. Aujourd’hui' : '. Today') : '')}
              style={{ flex: 1, height: 24, borderRadius: 5, borderWidth: today ? 2 : 0,
                borderColor: colors.primary, backgroundColor: count ? colors.success : colors.border,
                alignItems: 'center', justifyContent: 'center' }}>
              {today && count > 0 ? (
                <MaterialCommunityIcons testID="home-today-read-check" accessible={false}
                  name="check" size={14} color={colors.successContrast} />
              ) : null}
            </View>
          );
        })}
      </View>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 8 }}>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
          <View accessible={false} style={{ width: 10, height: 10, borderRadius: 3, backgroundColor: colors.success }} />
          <Text style={{ color: colors.mutedText, fontSize: 12 }}>{french ? 'Jour de lecture' : 'Day read'}</Text>
        </View>
        <Text style={{ color: colors.mutedText, fontSize: 12, fontWeight: '600' }}>{french ? 'Aujourd’hui' : 'Today'}</Text>
      </View>
    </View>
  );
}

function LoadingState() {
  const { colors } = useTheme();

  return (
    <View accessibilityLiveRegion="polite" style={{ flex: 1, alignItems: 'center', justifyContent: 'center', gap: 12 }}>
      <ActivityIndicator color={colors.primary} />
      <Text selectable style={{ color: colors.mutedText }}>Loading your reading dashboard…</Text>
    </View>
  );
}

export function HomeDashboard() {
  const { colors } = useTheme();
  const router = useRouter();
  const { data, isPending, isRefetchError, isRefetching, refresh } = useBootstrap();

  const { mutation, save, notice, dismissNotice } = useHomeReading(data?.home, refresh);

  if (isPending) {
    return <LoadingState />;
  }

  if (!data) {
    return (
      <View
        accessibilityLiveRegion="polite"
        style={{ flex: 1, alignItems: 'center', justifyContent: 'center', gap: themeTokens.spacing.section, padding: themeTokens.spacing.screen }}
      >
        <Text selectable style={{ color: colors.text, fontSize: 20, fontWeight: '700', textAlign: 'center' }}>
          Your dashboard could not be loaded
        </Text>
        <Text selectable style={{ color: colors.mutedText, textAlign: 'center' }}>
          Check your connection and try again.
        </Text>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Retry loading dashboard"
          accessibilityHint="Requests your latest reading dashboard"
          onPress={() => void refresh()}
          style={{
            minHeight: themeTokens.minimumTouchTarget,
            justifyContent: 'center',
            paddingHorizontal: themeTokens.spacing.section,
            borderRadius: themeTokens.radius.control,
            backgroundColor: colors.primary,
          }}
        >
          <Text style={{ color: colors.primaryContrast, fontWeight: '700' }}>Try again</Text>
        </Pressable>
      </View>
    );
  }

  const { home } = data;
  const french = home?.locale === 'fr';
  const log = () => router.navigate('/(tabs)/log');
  const passage = notice?.passage ? notice.passage + ' · ' : '';
  const confirmation = notice?.first
    ? (french ? 'Bravo pour votre première lecture !' : 'Your first reading is logged!')
    : notice?.action === 'apply'
      ? (french ? 'Lecture appliquée au plan.' : 'Applied to your plan.')
      : passage + (french ? 'Lecture enregistrée.' : 'Reading logged.');

  return (
    <>
      <ScrollView
        testID="home-dashboard"
        contentInsetAdjustmentBehavior="automatic"
        contentContainerStyle={{ gap: 16, padding: themeTokens.spacing.section }}
        refreshControl={
          <RefreshControl
            testID="home-refresh-control"
            refreshing={isRefetching}
            onRefresh={() => void refresh()}
            tintColor={colors.primary}
          />
        }
        style={{ flex: 1, backgroundColor: colors.background }}
      >
        <Text style={{ color: colors.mutedText, fontWeight: '600' }}>{formatDate(data.today, french)}</Text>
        {isRefetchError || mutation.isError ? (
          <Pressable accessibilityRole="button" onPress={() => void refresh()}
            style={{ minHeight: themeTokens.minimumTouchTarget, justifyContent: 'center' }}>
            <Text accessibilityLiveRegion="polite" style={{ color: colors.danger }}>
              {isRefetchError ? (french ? 'Actualisation impossible' : 'We couldn’t refresh your dashboard')
                : (french ? 'Enregistrement non confirmé.' : 'Couldn’t confirm your reading. Check your progress.')}
            </Text>
            <Text style={{ color: colors.primary }}>{french ? 'Actualiser' : 'Refresh'}</Text>
          </Pressable>
        ) : null}
        {home ? (
          <HomeReadingCards home={home} busy={isRefetching || isRefetchError || mutation.isPending}
            kept={mutation.isSuccess && mutation.data?.action === 'independent'} onSave={save} onLog={log}
            onPlans={() => router.navigate('/(tabs)/plans')} />
        ) : (
          <Pressable accessibilityRole="button" onPress={log} style={{ minHeight: themeTokens.minimumTouchTarget }}>
            <Text style={{ color: colors.primary }}>Log a reading</Text>
          </Pressable>
        )}
        {!home?.first ? <ReadingRhythm data={data} french={french} /> : null}
      </ScrollView>
      {notice ? (
        <TransientNotice message={confirmation} bottom={8} onDismiss={dismissNotice} />
      ) : null}
    </>
  );
}
