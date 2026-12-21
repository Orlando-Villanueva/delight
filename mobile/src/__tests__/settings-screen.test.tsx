import * as Application from 'expo-application';
import * as Linking from 'expo-linking';
import { fireEvent, render, screen } from '@testing-library/react-native';
import { AccessibilityInfo } from 'react-native';

import { SettingsScreen } from '@/components/settings-screen';

jest.mock('expo-application', () => ({
  __esModule: true,
  nativeApplicationVersion: '0.1.5',
  nativeBuildVersion: '19',
}));
jest.mock('expo-linking', () => ({ openURL: jest.fn() }));
jest.mock('@/components/native-reminder-settings', () => ({
  NativeReminderSettings: () => null,
}));
jest.mock('@/components/android-update-settings', () => ({
  AndroidUpdateSettings: () => null,
}));
jest.mock('@/config/web-environment', () => ({
  getWebBaseUrl: () => 'https://delight-staging.laravel.cloud',
}));

describe('settings screen', () => {
  beforeEach(() => {
    Object.defineProperty(Application, 'nativeApplicationVersion', {
      value: '0.1.5',
      configurable: true,
    });
    Object.defineProperty(Application, 'nativeBuildVersion', { value: '19', configurable: true });
    jest.mocked(Linking.openURL).mockReset();
    jest.mocked(Linking.openURL).mockResolvedValue(true);
  });

  it('shows the installed native version and build in About', async () => {
    await render(<SettingsScreen />);

    expect(screen.getByText('ABOUT')).toBeOnTheScreen();
    expect(screen.getByText('Delight 0.1.5 (build 19)')).toBeOnTheScreen();
  });

  it('shows only the version when native build metadata is unavailable', async () => {
    Object.defineProperty(Application, 'nativeBuildVersion', { value: null, configurable: true });
    await render(<SettingsScreen />);

    expect(screen.getByText('Delight 0.1.5')).toBeOnTheScreen();
  });

  it('does not show a guessed version when native app metadata is unavailable', async () => {
    Object.defineProperty(Application, 'nativeApplicationVersion', {
      value: null,
      configurable: true,
    });
    await render(<SettingsScreen />);

    expect(screen.queryByText('ABOUT')).toBeNull();
  });

  it('opens the privacy, support, and deletion resources', async () => {
    await render(<SettingsScreen />);

    expect(screen.getByText('HELP & LEGAL')).toBeOnTheScreen();
    expect(screen.getByText('ACCOUNT')).toBeOnTheScreen();
    expect(screen.getByLabelText('Privacy policy')).toHaveProp('accessibilityRole', 'link');
    expect(screen.getByLabelText('Contact support')).toHaveProp('accessibilityRole', 'link');
    expect(screen.getByLabelText('Request account deletion')).toHaveProp(
      'accessibilityRole',
      'link',
    );

    await fireEvent.press(screen.getByLabelText('Privacy policy'));
    await fireEvent.press(screen.getByLabelText('Contact support'));
    await fireEvent.press(screen.getByLabelText('Request account deletion'));

    expect(Linking.openURL).toHaveBeenNthCalledWith(
      1,
      'https://delight-staging.laravel.cloud/privacy-policy',
    );
    expect(screen.getByText('orlando@mydelight.app')).toBeOnTheScreen();
    expect(Linking.openURL).toHaveBeenNthCalledWith(2, 'mailto:orlando@mydelight.app');
    expect(Linking.openURL).toHaveBeenNthCalledWith(
      3,
      'https://delight-staging.laravel.cloud/account-deletion',
    );
  });

  it('shows and announces a recoverable error when a resource cannot open', async () => {
    jest.mocked(Linking.openURL).mockRejectedValueOnce(new Error('No browser available'));
    await render(<SettingsScreen />);

    await fireEvent.press(screen.getByLabelText('Privacy policy'));

    const message = 'That resource could not be opened. Try again.';
    expect(await screen.findByText(message)).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(message);
  });
});
