import { Stack } from 'expo-router/stack';

import { PlansScreen } from '@/components/plans-screen';

export default function Catalog() {
  return (
    <>
      <Stack.Screen options={{ title: 'Browse plans' }} />
      <PlansScreen catalog />
    </>
  );
}
