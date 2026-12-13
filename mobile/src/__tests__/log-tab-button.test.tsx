import { fireEvent, render, screen } from '@testing-library/react-native';

import { bottomNavigationIcons } from '@/components/bottom-navigation-icon';
import { LogTabButton } from '@/components/log-tab-button';

describe('trailing Log action', () => {
  it('uses an accessible action label and opens the Log route when pressed', async () => {
    const onPress = jest.fn();

    await render(<LogTabButton onPress={onPress} />);

    const button = screen.getByRole('button', { name: 'Log a reading' });
    await fireEvent.press(button);

    expect(onPress).toHaveBeenCalledTimes(1);
    expect(button.props.accessibilityState?.selected).toBeUndefined();
    expect(button).toHaveStyle({ flex: 1, minHeight: 44 });
    expect(bottomNavigationIcons.log).toBe('plus');
    expect(screen.getByTestId('log-tab-icon')).toBeOnTheScreen();
    expect(screen.queryByText('Log')).not.toBeOnTheScreen();
  });
});
