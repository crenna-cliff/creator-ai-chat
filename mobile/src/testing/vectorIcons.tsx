import { View } from 'react-native';

export function Ionicons({ name }: { name: string }) {
  return <View testID={`icon-${name}`} accessibilityElementsHidden importantForAccessibility="no" />;
}

Ionicons.glyphMap = {} as Record<string, number>;
