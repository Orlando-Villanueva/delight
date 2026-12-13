import type { GestureResponderEvent } from 'react-native';
import { Pressable, View } from 'react-native';

import { BottomNavigationIcon, bottomNavigationIcons } from '@/components/bottom-navigation-icon';
import { themeTokens } from '@/theme/tokens';
import { useTheme } from '@/theme/use-theme';

type LogTabButtonProps = {
  onPress?: ((event: GestureResponderEvent) => void) | null;
  testID?: string;
};

export function LogTabButton({ onPress, testID }: Readonly<LogTabButtonProps>) {
  const { colors } = useTheme();

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel="Log a reading"
      accessibilityHint="Opens the reading log"
      onPress={onPress}
      testID={testID}
      style={({ pressed }) => ({
        flex: 1,
        minHeight: themeTokens.minimumTouchTarget,
        alignItems: 'center',
        justifyContent: 'center',
        opacity: pressed ? 0.82 : 1,
      })}
    >
      <View
        pointerEvents="none"
        style={{
          width: 48,
          height: 44,
          borderRadius: themeTokens.radius.card,
          alignItems: 'center',
          justifyContent: 'center',
          backgroundColor: colors.accentAction,
        }}
      >
        <BottomNavigationIcon
          color={colors.accentActionContrast}
          name={bottomNavigationIcons.log}
          size={28}
          testID="log-tab-icon"
        />
      </View>
    </Pressable>
  );
}
