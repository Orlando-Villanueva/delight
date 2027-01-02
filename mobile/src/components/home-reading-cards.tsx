import { MaterialCommunityIcons } from '@expo/vector-icons';
import { Pressable, Text, View } from 'react-native';

import type { HomeAction, HomeReading } from '@/api/home';
import { bottomNavigationIcons } from '@/components/bottom-navigation-icon';
import { HomeLandscape } from '@/components/home-landscape';
import { themeTokens } from '@/theme/tokens';
import { useTheme } from '@/theme/use-theme';

type Chapter = HomeReading['suggestions'][number];
type Props = Readonly<{
  home: HomeReading;
  busy: boolean;
  kept: boolean;
  onSave: (action: HomeAction) => void;
  onLog: () => void;
  onPlans: () => void;
}>;

function passage(chapter: Chapter) {
  return `${chapter.book_name} ${chapter.chapter}`;
}

function Action({
  label, accessibilityLabel, onPress, busy = false, variant = 'primary', check = false,
}: Readonly<{
  label: string;
  accessibilityLabel?: string;
  onPress: () => void;
  busy?: boolean;
  variant?: 'primary' | 'text' | 'outline';
  check?: boolean;
}>) {
  const { colors } = useTheme();
  const primary = variant === 'primary';
  const color = primary ? colors.primaryContrast : colors.primary;

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={accessibilityLabel ?? label}
      accessibilityState={{ disabled: busy }}
      disabled={busy}
      onPress={onPress}
      style={({ pressed }) => ({
        minHeight: themeTokens.minimumTouchTarget,
        borderRadius: themeTokens.radius.control,
        paddingHorizontal: variant === 'text' ? 10 : 14,
        paddingVertical: 8,
        flexDirection: 'row',
        alignItems: 'center',
        justifyContent: 'center',
        gap: 6,
        backgroundColor: primary ? colors.primary : colors.surface,
        borderWidth: variant === 'outline' ? 1 : 0,
        borderColor: colors.border,
        opacity: busy ? 0.5 : pressed ? 0.75 : 1,
      })}
    >
      {check ? <MaterialCommunityIcons accessible={false} name="check" size={19} color={color} /> : null}
      <Text style={{ color, fontSize: 14, fontWeight: '700', flexShrink: 1 }}>{label}</Text>
    </Pressable>
  );
}

const copyByLocale = {
  en: {
    day: (n: number) => `Day ${n}`, complete: (n: number) => `Day ${n} complete`,
    blocked: 'Already counted toward another plan day. Read again tomorrow to count it here.',
    retryTomorrow: 'Resume tomorrow',
    place: 'A PLACE TO BEGIN', already: 'Already logged',
    chapters: (n: number, total: number, complete: boolean) => `${n} of ${total} chapter${total === 1 ? '' : 's'}${complete ? '' : ' complete'}`,
    progress: 'Plan progress', mark: 'Mark as read', markPassage: (name: string) => `Mark ${name} as read`,
    intro: 'Read this chapter in your Bible or favorite Bible app, then come back to record your reading.',
    continueDay: (n: number) => `Continue to Day ${n} →`, viewPlan: 'View plan', logOther: 'Log something else',
    loggedToday: 'Logged today', apply: 'Apply to plan', keep: 'Keep reading?', returning: 'Pick up where you left off',
    continueReading: 'Continue reading', lastRead: 'Last read', yourReading: 'Your reading', noReading: 'No reading yet',
    log: 'Log a reading', explore: 'Explore plans',
  },
  fr: {
    day: (n: number) => `Jour ${n}`, complete: (n: number) => `Jour ${n} terminé`,
    blocked: 'Déjà comptabilisé pour un autre jour du plan. Relisez ce passage demain pour ce jour.',
    retryTomorrow: 'À reprendre demain',
    place: 'UN POINT DE DÉPART', already: 'Déjà lu',
    chapters: (n: number, total: number, complete: boolean) => `${n} chapitre${n === 1 ? '' : 's'} sur ${total}${complete ? '' : n === 1 ? ' terminé' : ' terminés'}`,
    progress: 'Progression du plan', mark: 'Marquer comme lu', markPassage: (name: string) => `Marquer ${name} comme lu`,
    intro: 'Lisez ce chapitre dans votre Bible ou votre application biblique préférée, puis revenez enregistrer votre lecture.',
    continueDay: (n: number) => `Continuer au jour ${n} →`, viewPlan: 'Voir le plan', logOther: 'Enregistrer une autre lecture',
    loggedToday: 'Lu aujourd’hui', apply: 'Appliquer au plan', keep: 'Continuer la lecture?', returning: 'Reprenez où vous en étiez',
    continueReading: 'Continuer la lecture', lastRead: 'Dernière lecture', yourReading: 'Votre lecture', noReading: 'Aucune lecture',
    log: 'Enregistrer une lecture', explore: 'Explorer les plans',
  },
} as const;

export function HomeReadingCards({ home, busy, kept, onSave, onLog, onPlans }: Props) {
  const { colors } = useTheme();
  const copy = copyByLocale[home.locale === 'fr' ? 'fr' : 'en'];
  const plan = home.plan;
  const completed = plan?.chapters.filter((chapter) => chapter.completed).length ?? 0;
  const matches = plan?.chapters.filter((chapter) => !chapter.completed && chapter.logged_today) ?? [];
  const blocked = plan?.chapters.filter((chapter) => chapter.credited_elsewhere) ?? [];
  const next = plan?.chapters.find((chapter) =>
    !chapter.completed && !chapter.logged_today && !chapter.credited_elsewhere);
  const applyFirst = matches.length > 0 && !next;
  const heroChapter = plan ? next : home.starter;
  const heroTitle = plan?.complete
    ? copy.complete(plan.day)
    : heroChapter ? passage(heroChapter) : applyFirst ? copy.already : copy.retryTomorrow;
  const cardStyle = {
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: themeTokens.radius.card,
    backgroundColor: colors.surface,
    padding: themeTokens.spacing.section,
  } as const;
  const saveChapter = (chapter: Chapter, action: 'plan' | 'independent') => {
    onSave({ action, book_id: chapter.book_id, chapter: chapter.chapter });
  };

  return (
    <View style={{ gap: 14 }}>
      {plan || home.starter ? (
        <View style={{ ...cardStyle, overflow: 'hidden' }}>
          <HomeLandscape intro={!plan} />
          <View style={{ gap: 12 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 7 }}>
              <MaterialCommunityIcons
                accessible={false}
                name={plan ? bottomNavigationIcons.plans : 'book-open-page-variant-outline'}
                size={18}
                color={colors.primary}
              />
              {plan ? (
                <Text style={{ flexShrink: 1, color: colors.mutedText, fontSize: 14 }}>
                  <Text style={{ color: colors.text, fontWeight: '600' }}>{plan.name}</Text>
                  {' · ' + copy.day(plan.day)}
                </Text>
              ) : (
                <Text style={{ flexShrink: 1, color: colors.primary, fontSize: 12, fontWeight: '700', letterSpacing: 1 }}>
                  {copy.place}
                </Text>
              )}
            </View>
            <Text accessibilityRole="header" style={{ color: colors.text, fontSize: 29, fontWeight: '700', maxWidth: '68%' }}>
              {heroTitle}
            </Text>
            {plan ? (
              <>
                <Text style={{ color: colors.mutedText, fontSize: 14, maxWidth: '65%' }}>
                  {plan.complete ? `${plan.chapters.map(passage).join(', ')} · ` : ''}
                  {copy.chapters(completed, plan.chapters.length, plan.complete)}
                </Text>
                <View
                  accessible
                  accessibilityRole="progressbar"
                  accessibilityLabel={copy.progress}
                  accessibilityValue={{ min: 0, max: plan.chapters.length, now: completed,
                    text: copy.chapters(completed, plan.chapters.length, false) }}
                  style={{ flexDirection: 'row', gap: 5, width: '58%', maxWidth: 270 }}
                >
                  {plan.chapters.map((chapter, index) => (
                    <View key={`${chapter.book_id}-${chapter.chapter}-${index}`} style={{
                      height: 6, flex: 1, borderRadius: 4,
                      backgroundColor: chapter.completed ? colors.success : colors.border,
                    }} />
                  ))}
                </View>
              </>
            ) : (
              <Text style={{ color: colors.mutedText, fontSize: 14, lineHeight: 21 }}>
                {copy.intro}
              </Text>
            )}
            {blocked.length ? (
              <Text style={{ color: colors.text, backgroundColor: colors.surface, padding: 10,
                borderRadius: themeTokens.radius.control }}>
                {blocked.map(passage).join(', ')} · {copy.blocked}
              </Text>
            ) : null}
            {applyFirst ? (
              <Text style={{ color: colors.text, maxWidth: '65%' }}>{matches.map(passage).join(', ')}</Text>
            ) : null}
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, alignItems: 'center' }}>
              {applyFirst ? (
                <Action label={copy.apply} check busy={busy} onPress={() => onSave({ action: 'apply' })} />
              ) : null}
              {heroChapter ? (
                <Action
                  label={copy.mark}
                  accessibilityLabel={copy.markPassage(passage(heroChapter))}
                  busy={busy}
                  check
                  onPress={() => saveChapter(heroChapter, plan ? 'plan' : 'independent')}
                />
              ) : null}
              {plan ? (
                <Action
                  label={plan.complete && plan.next_day ? copy.continueDay(plan.next_day) : copy.viewPlan}
                  variant={plan.complete && plan.next_day ? 'primary' : 'text'}
                  onPress={onPlans}
                />
              ) : <Action label={copy.logOther} variant="text" onPress={onLog} />}
            </View>
            {matches.length && !applyFirst ? (
              <View style={{ padding: 12, borderRadius: themeTokens.radius.control, backgroundColor: colors.surface }}>
                <Text style={{ color: colors.text, fontSize: 14 }}>{copy.loggedToday} · {matches.map(passage).join(', ')}</Text>
                <Action label={copy.apply} variant="text" busy={busy} onPress={() => onSave({ action: 'apply' })} />
              </View>
            ) : null}
          </View>
        </View>
      ) : null}
      {home.starter ? <Action label={copy.explore} variant="text" onPress={onPlans} /> : null}
      {home.suggestions.length ? (
        <View style={{ ...cardStyle, gap: 4 }}>
          <Text accessibilityRole="header" style={{ color: colors.text, fontSize: 19, fontWeight: '700' }}>
            {kept ? copy.keep : home.returning ? copy.returning : copy.continueReading}
          </Text>
          {home.suggestions.map((chapter, index) => (
            <View key={`${chapter.book_id}-${chapter.chapter}`} style={{
              flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between',
              gap: 8, paddingVertical: 12, borderTopWidth: index ? 1 : 0, borderTopColor: colors.border,
            }}>
              <View style={{ flexShrink: 1 }}>
                <Text style={{ color: colors.text, fontSize: 18, fontWeight: '700' }}>{passage(chapter)}</Text>
                <Text style={{ color: colors.mutedText, fontSize: 14 }}>
                  {copy.lastRead} · {chapter.book_name} {chapter.chapter - 1}
                </Text>
              </View>
              <Action
                label={copy.mark}
                accessibilityLabel={copy.markPassage(passage(chapter))}
                variant="outline"
                check
                busy={busy}
                onPress={() => saveChapter(chapter, 'independent')}
              />
            </View>
          ))}
        </View>
      ) : !plan && !home.starter ? (
        <View style={{ ...cardStyle, gap: 12 }}>
          <Text accessibilityRole="header" style={{ color: colors.text, fontSize: 19, fontWeight: '700' }}>
            {kept ? copy.keep : copy.yourReading}
          </Text>
          <Text style={{ color: colors.mutedText, fontSize: 14 }}>{copy.lastRead} · {home.last ?? copy.noReading}</Text>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>
            <Action label={copy.log} onPress={onLog} />
            <Action label={copy.explore} variant="text" onPress={onPlans} />
          </View>
        </View>
      ) : null}
      {(plan || home.suggestions.length) ? (
        <Action label={copy.logOther} variant="text" onPress={onLog} />
      ) : null}
    </View>
  );
}
