import { Ionicons } from '@expo/vector-icons';
import { useState } from 'react';
import { Image, StyleSheet, View } from 'react-native';

import type { AuthorType } from '@/api/types';

import { Text } from './Text';
import { avatarPalette, useTheme } from './tokens';

interface Props {
  name: string;
  kind?: AuthorType;
  size?: number;
  seed?: string;
  imageUrl?: string | null;
  testID?: string;
}

function initials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  return ((parts[0]?.[0] ?? '?') + (parts.length > 1 ? (parts.at(-1)?.[0] ?? '') : '')).toUpperCase();
}

export function fanColour(seed: string): string {
  const hash = [...seed.toLowerCase()].reduce((total, char) => (Math.imul(total, 31) + char.charCodeAt(0)) >>> 0, 7);
  return avatarPalette.fans[hash % avatarPalette.fans.length] ?? avatarPalette.fans[0];
}

export function Avatar({ name, kind = 'fan', size = 36, seed, imageUrl = null, testID }: Props) {
  const theme = useTheme();
  const [failedUrl, setFailedUrl] = useState<string | null>(null);
  const box = { width: size, height: size, borderRadius: size / 2 };
  const hidden = { 'aria-hidden': true, focusable: false, accessibilityElementsHidden: true, importantForAccessibility: 'no' } as const;
  const id = testID ?? `avatar-${kind}`;

  if (kind === 'ai') {
    const badge = Math.max(size * 0.46, 14);
    return (
      <View style={{ width: size, height: size }} testID={id} {...hidden}>
        <View style={[styles.base, box, { backgroundColor: theme.primarySoft, borderColor: theme.primary, borderWidth: 1.5 }]}>
          <Ionicons name="sparkles" size={size * 0.5} color={theme.onPrimarySoft} />
        </View>
        <View style={[styles.badge, { minWidth: badge, height: Math.max(badge * 0.8, 13), borderRadius: badge, backgroundColor: theme.primary }]} testID="avatar-ai-badge">
          <Text style={{ color: theme.onPrimary, fontSize: Math.max(badge * 0.58, 9), lineHeight: Math.max(badge * 0.7, 11), fontWeight: '700' }}>AI</Text>
        </View>
      </View>
    );
  }

  if (kind === 'creator' && imageUrl && failedUrl !== imageUrl) {
    return (
      <View style={[styles.base, box, styles.clip, { backgroundColor: avatarPalette.creator }]} testID={id} {...hidden}>
        <Image source={{ uri: imageUrl }} alt="" style={box} resizeMode="cover" testID="avatar-image" onError={() => setFailedUrl(imageUrl)} />
      </View>
    );
  }

  const background = kind === 'creator' ? avatarPalette.creator : kind === 'team' ? avatarPalette.team : fanColour(seed ?? name);

  return (
    <View style={[styles.base, box, { backgroundColor: background }]} testID={id} {...hidden}>
      {kind === 'team' ? (
        <Ionicons name="people" size={size * 0.5} color={avatarPalette.onAvatar} />
      ) : (
        <Text variant="captionStrong" style={{ color: avatarPalette.onAvatar, fontSize: size * 0.4 }}>
          {kind === 'creator' ? (name.trim()[0] ?? '?').toUpperCase() : initials(name)}
        </Text>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  base: { alignItems: 'center', justifyContent: 'center' },
  clip: { overflow: 'hidden' },
  badge: { position: 'absolute', right: -4, bottom: 0, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 3 },
});
