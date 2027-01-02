import { useEffect, useState } from 'react';
import { AppState, Image, View } from 'react-native';

import { useTheme } from '@/theme/use-theme';

const light = {
  sunrise: require('../../assets/images/home-sunrise.png'),
  daytime: require('../../assets/images/home-daytime.png'),
  sunset: require('../../assets/images/home-sunset.png'),
  night: require('../../assets/images/home-night.png'),
};
const dark = {
  ...light,
  sunrise: require('../../assets/images/home-sunrise-dark.png'),
  sunset: require('../../assets/images/home-sunset-dark.png'),
  night: require('../../assets/images/home-night-dark.png'),
};

function scene(): keyof typeof light {
  const hour = new Date().getHours();
  if (hour < 5 || hour >= 20) return 'night';
  if (hour < 8) return 'sunrise';
  return hour < 17 ? 'daytime' : 'sunset';
}

export function HomeLandscape({ intro }: Readonly<{ intro: boolean }>) {
  const { mode } = useTheme();
  const [period, setPeriod] = useState(scene);

  useEffect(() => {
    const update = () => setPeriod(scene());
    const timer = setInterval(update, 60000);
    const subscription = AppState.addEventListener('change', update);
    return () => {
      clearInterval(timer);
      subscription.remove();
    };
  }, []);

  return (
    <View
      pointerEvents="none"
      importantForAccessibility="no-hide-descendants"
      style={{ position: 'absolute', top: 0, right: 0, bottom: 0, width: '46%', opacity: intro ? 0.22 : 1 }}
    >
      <Image
        accessible={false}
        source={(mode === 'dark' ? dark : light)[period]}
        resizeMode="stretch"
        style={{ width: '100%', height: '100%' }}
      />
    </View>
  );
}
