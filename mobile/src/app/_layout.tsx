import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';

import { AuthProvider, useAuth } from '@/context/auth';

export default function RootLayout() {
  return (
    <AuthProvider>
      <SafeAreaProvider>
        <StatusBar style="auto" />
        <RacineNavigation />
      </SafeAreaProvider>
    </AuthProvider>
  );
}

function RacineNavigation() {
  const { connecte, doitChangerMotDePasse } = useAuth();

  return (
    <Stack screenOptions={{ headerShown: false }}>
      <Stack.Protected guard={!connecte}>
        <Stack.Screen name="login" />
      </Stack.Protected>
      <Stack.Protected guard={connecte && doitChangerMotDePasse}>
        <Stack.Screen name="changer-mot-de-passe" />
      </Stack.Protected>
      <Stack.Protected guard={connecte && !doitChangerMotDePasse}>
        <Stack.Screen name="(app)" />
      </Stack.Protected>
    </Stack>
  );
}
