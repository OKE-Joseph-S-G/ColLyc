import { useEffect, useState } from 'react';
import { Ionicons } from '@expo/vector-icons';
import { Tabs } from 'expo-router';

import { useAuth } from '@/context/auth';
import { requete } from '@/lib/api';
import { Palette } from '@/lib/theme';

export default function AppTabsLayout() {
  const { token } = useAuth();
  const [nonLuesAnnonces, setNonLuesAnnonces] = useState(0);
  const [nonLuesNotifications, setNonLuesNotifications] = useState(0);

  useEffect(() => {
    if (!token) return;

    let actif = true;

    const rafraichir = async () => {
      try {
        const [annonces, notifications] = await Promise.all([
          requete<{ nombre: number }>('/annonces/non-lues', { token }),
          requete<{ nombre: number }>('/notifications/non-lues', { token }),
        ]);

        if (actif) {
          setNonLuesAnnonces(annonces.nombre ?? 0);
          setNonLuesNotifications(notifications.nombre ?? 0);
        }
      } catch {
        // Silencieux : un compteur n'est pas un motif d'interruption.
      }
    };

    rafraichir();
    const minuteur = setInterval(rafraichir, 30000);

    return () => {
      actif = false;
      clearInterval(minuteur);
    };
  }, [token]);

  return (
    <Tabs
      screenOptions={{
        tabBarActiveTintColor: Palette.emeraude,
        tabBarInactiveTintColor: Palette.gris,
        headerStyle: { backgroundColor: Palette.blanc },
        headerTitleStyle: { color: Palette.ardoise, fontWeight: '800' },
        tabBarStyle: { borderTopColor: Palette.bordure },
      }}
    >
      <Tabs.Screen
        name="index"
        options={{
          title: 'Accueil',
          tabBarIcon: ({ color, size }) => <Ionicons name="home-outline" color={color} size={size} />,
        }}
      />
      <Tabs.Screen
        name="annonces"
        options={{
          title: 'Annonces',
          tabBarBadge: nonLuesAnnonces > 0 ? nonLuesAnnonces : undefined,
          tabBarIcon: ({ color, size }) => <Ionicons name="megaphone-outline" color={color} size={size} />,
        }}
      />
      <Tabs.Screen
        name="notifications"
        options={{
          title: 'Notifications',
          tabBarBadge: nonLuesNotifications > 0 ? nonLuesNotifications : undefined,
          tabBarIcon: ({ color, size }) => <Ionicons name="notifications-outline" color={color} size={size} />,
        }}
      />
      <Tabs.Screen
        name="profil"
        options={{
          title: 'Profil',
          tabBarIcon: ({ color, size }) => <Ionicons name="person-outline" color={color} size={size} />,
        }}
      />
      <Tabs.Screen name="enfant/[id]" options={{ href: null }} />
    </Tabs>
  );
}
