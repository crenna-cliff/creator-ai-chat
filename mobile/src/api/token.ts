import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

const KEY = 'creatorchat_api_token';

let cached: string | null | undefined;

export function isNative(): boolean {
  return Platform.OS !== 'web';
}

export async function getToken(): Promise<string | null> {
  if (cached === undefined) {
    cached = await SecureStore.getItemAsync(KEY);
  }
  return cached;
}

export async function saveToken(token: string): Promise<void> {
  await SecureStore.setItemAsync(KEY, token);
  cached = token;
}

export async function clearToken(): Promise<void> {
  cached = null;
  await SecureStore.deleteItemAsync(KEY);
}
