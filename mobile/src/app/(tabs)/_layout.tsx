import { Tabs } from 'expo-router';
import type { BottomTabBarButtonProps } from 'expo-router/build/react-navigation/bottom-tabs';
import type { ColorValue } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { AuthGate } from '@/auth/auth-gate';
import { BottomNavigationIcon, bottomNavigationIcons } from '@/components/bottom-navigation-icon';
import { LogTabButton } from '@/components/log-tab-button';
import { StandardTabButton } from '@/components/standard-tab-button';
import { useTheme } from '@/theme/use-theme';

function renderLogAction({ onPress, testID }: BottomTabBarButtonProps) {
  return <LogTabButton onPress={onPress} testID={testID} />;
}

function renderStandardTabButton(props: BottomTabBarButtonProps) {
  return (
    <StandardTabButton
      {...props}
      accessibilityLabel={props['aria-label']}
      accessibilityState={{ selected: props['aria-selected'] }}
    />
  );
}

function renderHomeTabIcon({ color, size }: { color: ColorValue; size: number }) {
  return <BottomNavigationIcon color={color} name={bottomNavigationIcons.home} size={size} />;
}

function renderPlansTabIcon({ color, size }: { color: ColorValue; size: number }) {
  return <BottomNavigationIcon color={color} name={bottomNavigationIcons.plans} size={size} />;
}

function renderHistoryTabIcon({ color, size }: { color: ColorValue; size: number }) {
  return <BottomNavigationIcon color={color} name={bottomNavigationIcons.history} size={size} />;
}

export default function TabsLayout() {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();

  return (
    <AuthGate>
      <Tabs
        initialRouteName="home"
        screenOptions={{
          headerShown: false,
          tabBarActiveTintColor: colors.primary,
          tabBarInactiveTintColor: colors.mutedText,
          tabBarLabelPosition: 'below-icon',
          // Let Android lay out scaled text in the tab slot, not at its measured glyph width.
          tabBarLabelStyle: { alignSelf: 'stretch' },
          tabBarStyle: {
            height: 64 + insets.bottom,
            paddingBottom: insets.bottom,
            backgroundColor: colors.surface,
            borderTopColor: colors.border,
          },
        }}
      >
        <Tabs.Screen
          name="home"
          options={{
            title: 'Home',
            tabBarAccessibilityLabel: 'Home tab',
            tabBarButton: renderStandardTabButton,
            tabBarIcon: renderHomeTabIcon,
          }}
        />
        <Tabs.Screen
          name="plans"
          options={{
            title: 'Plans',
            popToTopOnBlur: true,
            tabBarAccessibilityLabel: 'Plans tab',
            tabBarButton: renderStandardTabButton,
            tabBarIcon: renderPlansTabIcon,
          }}
        />
        <Tabs.Screen
          name="history"
          options={{
            title: 'History',
            tabBarAccessibilityLabel: 'Reading history tab',
            tabBarButton: renderStandardTabButton,
            tabBarIcon: renderHistoryTabIcon,
          }}
        />
        <Tabs.Screen name="log" options={{ title: 'Log', tabBarButton: renderLogAction }} />
      </Tabs>
    </AuthGate>
  );
}
