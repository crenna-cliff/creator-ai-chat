import { Ionicons } from '@expo/vector-icons';
import { Tabs } from 'expo-router/js-tabs';
import type { ColorValue } from 'react-native';

import { useSession } from '@/chat/session';
import { useTheme } from '@/ui/tokens';

type IconName = keyof typeof Ionicons.glyphMap;

function tabIcon(active: IconName, inactive: IconName) {
  return function TabIcon({ color, size, focused }: { color: ColorValue; size: number; focused: boolean }) {
    return <Ionicons name={focused ? active : inactive} size={size} color={color as string} />;
  };
}

const HIDDEN = { tabBarItemStyle: { display: 'none' as const } };

export default function MainLayout() {
  const { user } = useSession();
  const theme = useTheme();
  const signedIn = user !== undefined && user !== null;
  const staff = signedIn && user.role !== 'fan';
  const fan = signedIn && user.role === 'fan';

  return (
    <Tabs
      screenOptions={{
        headerShown: false,
        tabBarActiveTintColor: theme.primary,
        tabBarInactiveTintColor: theme.muted,
        tabBarLabelStyle: { fontSize: 12, fontWeight: '600' },
        tabBarStyle: signedIn
          ? { backgroundColor: theme.surface, borderTopColor: theme.border, minHeight: 56 }
          : { display: 'none' },
      }}
    >
      <Tabs.Screen name="index" options={{ title: 'Chats', tabBarIcon: tabIcon('chatbubbles', 'chatbubbles-outline'), ...(fan ? {} : HIDDEN) }} />
      <Tabs.Screen name="inbox" options={{ title: 'Inbox', tabBarIcon: tabIcon('mail', 'mail-outline'), ...(staff ? {} : HIDDEN) }} />
      <Tabs.Screen name="fans" options={{ title: 'Fans', tabBarIcon: tabIcon('people', 'people-outline'), ...(staff ? {} : HIDDEN) }} />
      <Tabs.Screen name="dashboard" options={{ title: 'Dashboard', tabBarIcon: tabIcon('stats-chart', 'stats-chart-outline'), ...(staff ? {} : HIDDEN) }} />
      <Tabs.Screen name="settings" options={{ title: 'Settings', tabBarIcon: tabIcon('settings', 'settings-outline') }} />
    </Tabs>
  );
}
