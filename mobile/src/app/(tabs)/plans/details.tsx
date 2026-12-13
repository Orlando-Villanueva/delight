import { useLocalSearchParams } from 'expo-router';
import { Stack } from 'expo-router/stack';

import { PlansScreen } from '@/components/plans-screen';

export default function Details() {
  const { slug } = useLocalSearchParams<{ slug: string }>();

  return (
    <>
      <Stack.Screen options={{ title: 'Plan details' }} />
      <PlansScreen slug={slug} />
    </>
  );
}
