const { describe, expect, it } = require('@jest/globals');
const fs = require('node:fs');
const path = require('node:path');

const createAppConfig = require('../../app.config');
const easConfig = require(path.resolve(process.cwd(), 'eas.json'));

function configFor(appVariant) {
  const previousAppVariant = process.env.APP_VARIANT;

  process.env.APP_VARIANT = appVariant;

  try {
    return createAppConfig({ config: {} });
  } finally {
    if (previousAppVariant === undefined) {
      delete process.env.APP_VARIANT;
    } else {
      process.env.APP_VARIANT = previousAppVariant;
    }
  }
}

function configForWithApiOverride(appVariant, apiUrl) {
  const previousApiUrl = process.env.EXPO_PUBLIC_API_URL;
  process.env.EXPO_PUBLIC_API_URL = apiUrl;

  try {
    return configFor(appVariant);
  } finally {
    if (previousApiUrl === undefined) {
      delete process.env.EXPO_PUBLIC_API_URL;
    } else {
      process.env.EXPO_PUBLIC_API_URL = previousApiUrl;
    }
  }
}

function configForWithUpdateChecker(appVariant, enabled) {
  const previousCheckerSetting = process.env.EXPO_PUBLIC_ANDROID_UPDATE_CHECKER_ENABLED;

  if (enabled === undefined) {
    delete process.env.EXPO_PUBLIC_ANDROID_UPDATE_CHECKER_ENABLED;
  } else {
    process.env.EXPO_PUBLIC_ANDROID_UPDATE_CHECKER_ENABLED = String(enabled);
  }

  try {
    return configFor(appVariant);
  } finally {
    if (previousCheckerSetting === undefined) {
      delete process.env.EXPO_PUBLIC_ANDROID_UPDATE_CHECKER_ENABLED;
    } else {
      process.env.EXPO_PUBLIC_ANDROID_UPDATE_CHECKER_ENABLED = previousCheckerSetting;
    }
  }
}

function configForWithGoogle(appVariant, webClientId, iosUrlScheme) {
  const previousWebClientId = process.env.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID;
  const previousIosUrlScheme = process.env.EXPO_PUBLIC_GOOGLE_IOS_URL_SCHEME;
  process.env.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID = webClientId;
  process.env.EXPO_PUBLIC_GOOGLE_IOS_URL_SCHEME = iosUrlScheme;

  try {
    return configFor(appVariant);
  } finally {
    if (previousWebClientId === undefined) {
      delete process.env.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID;
    } else {
      process.env.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID = previousWebClientId;
    }
    if (previousIosUrlScheme === undefined) {
      delete process.env.EXPO_PUBLIC_GOOGLE_IOS_URL_SCHEME;
    } else {
      process.env.EXPO_PUBLIC_GOOGLE_IOS_URL_SCHEME = previousIosUrlScheme;
    }
  }
}

function configForWithoutGoogle(appVariant) {
  const previousWebClientId = process.env.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID;
  const previousIosUrlScheme = process.env.EXPO_PUBLIC_GOOGLE_IOS_URL_SCHEME;
  delete process.env.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID;
  delete process.env.EXPO_PUBLIC_GOOGLE_IOS_URL_SCHEME;

  try {
    return configFor(appVariant);
  } finally {
    if (previousWebClientId === undefined) {
      delete process.env.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID;
    } else {
      process.env.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID = previousWebClientId;
    }
    if (previousIosUrlScheme === undefined) {
      delete process.env.EXPO_PUBLIC_GOOGLE_IOS_URL_SCHEME;
    } else {
      process.env.EXPO_PUBLIC_GOOGLE_IOS_URL_SCHEME = previousIosUrlScheme;
    }
  }
}

describe('app configuration identities', () => {
  it.each(['development', 'preview', 'production'])('uses the Delight slug for the %s variant', (appVariant) => {
    expect(configFor(appVariant).slug).toBe('delight');
  });

  it.each(['development', 'preview', 'production'])('uses Delight branding for the %s native icon surfaces', (appVariant) => {
    const config = configFor(appVariant);
    const splashPlugin = config.plugins.find(([plugin]) => plugin === 'expo-splash-screen');

    expect(config.icon).toBe('./assets/images/delight-logo.png');
    expect(config.android.adaptiveIcon).toEqual({
      backgroundColor: '#0d67f9',
      foregroundImage: './assets/images/android-icon-foreground-delight.png',
    });
    expect(splashPlugin).toEqual([
      'expo-splash-screen',
      {
        backgroundColor: '#0f172a',
        image: './assets/images/delight-logo.png',
        imageWidth: 96,
      },
    ]);
  });

  it.each([
    ['development', 'com.orlandovillanueva.delight.preview'],
    ['preview', 'com.orlandovillanueva.delight.preview'],
    ['production', 'com.orlandovillanueva.delight'],
  ])('reserves the %s native identity', (appVariant, packageIdentifier) => {
    const config = configFor(appVariant);

    expect(config.ios.bundleIdentifier).toBe(packageIdentifier);
    expect(config.android.package).toBe(packageIdentifier);
  });

  it.each([
    ['development', 'com.orlandovillanueva.delight.preview'],
    ['preview', 'com.orlandovillanueva.delight.preview'],
    ['production', 'com.orlandovillanueva.delight'],
  ])('configures Firebase for the %s Android app', (appVariant, packageIdentifier) => {
    const config = configFor(appVariant);
    const googleServicesPath = path.resolve(process.cwd(), 'google-services.json');
    const googleServices = JSON.parse(fs.readFileSync(googleServicesPath, 'utf8'));
    const configuredPackages = googleServices.client.map(
      (client) => client.client_info.android_client_info.package_name,
    );

    expect(config.android.googleServicesFile).toBe('./google-services.json');
    expect(fs.existsSync(googleServicesPath)).toBe(true);
    expect(configuredPackages).toContain(packageIdentifier);
  });

  it.each([
    ['development', 'https://delight-staging.laravel.cloud'],
    ['preview', 'https://delight-staging.laravel.cloud'],
    ['production', 'https://mydelight.app'],
  ])('uses the matching %s web and API environment', (appVariant, apiUrl) => {
    expect(configFor(appVariant).extra.apiUrl).toBe(apiUrl);
  });

  it('allows a development override without changing preview or production targets', () => {
    expect(configForWithApiOverride('development', 'https://local.example').extra.apiUrl).toBe('https://local.example');
    expect(configForWithApiOverride('preview', 'https://local.example').extra.apiUrl).toBe('https://delight-staging.laravel.cloud');
    expect(configForWithApiOverride('production', 'https://local.example').extra.apiUrl).toBe('https://mydelight.app');
  });

  it('enables the checker for production and only explicitly opted-in development builds', () => {
    expect(configForWithUpdateChecker('production', false).extra.androidUpdateCheckerEnabled).toBe(true);
    expect(configForWithUpdateChecker('development', true).extra.androidUpdateCheckerEnabled).toBe(true);
    expect(configForWithUpdateChecker('development', false).extra.androidUpdateCheckerEnabled).toBe(false);
  });

  it('keeps the checker disabled for preview builds', () => {
    expect(configForWithUpdateChecker('preview', true).extra.androidUpdateCheckerEnabled).toBe(false);
  });

  it.each(['development', 'preview', 'production'])('links the %s variant to the existing EAS project', (appVariant) => {
    expect(configFor(appVariant).extra.eas.projectId).toBe('aa50d7fa-9028-4991-abb9-8f58d306cadf');
  });

  it.each(['development', 'preview', 'production'])('delegates the %s Android version code to EAS', (appVariant) => {
    expect(configFor(appVariant).android).not.toHaveProperty('versionCode');
  });

  it('builds the development client with staging identity and remote signing', () => {
    const profile = easConfig.build.development;
    const config = configFor(profile.env.APP_VARIANT);

    expect(profile).toMatchObject({
      developmentClient: true,
      distribution: 'internal',
      environment: 'preview',
      credentialsSource: 'remote',
      autoIncrement: true,
      android: { buildType: 'apk' },
    });
    expect(easConfig.cli.appVersionSource).toBe('remote');
    expect(config.android.package).toBe(configFor('preview').android.package);
    expect(config.android.package).not.toBe(configFor('production').android.package);
    expect(config.extra.apiUrl).toBe('https://delight-staging.laravel.cloud');
    expect(profile.env.EXPO_PUBLIC_API_URL).toBe(config.extra.apiUrl);
    expect(profile.env.EXPO_PUBLIC_ANDROID_UPDATE_CHECKER_ENABLED).toBe('true');
    expect(configForWithUpdateChecker('development', true).extra.androidUpdateCheckerEnabled).toBe(true);
  });

  it('keeps the production release version in sync with the package metadata', () => {
    const packageVersion = require('../../package.json').version;
    const packageLock = require('../../package-lock.json');

    expect(configFor('production').version).toBe(packageVersion);
    expect(packageLock.version).toBe(packageVersion);
    expect(packageLock.packages[''].version).toBe(packageVersion);
  });

  it('resolves the Play profile to a production AAB without development overrides', () => {
    const profile = easConfig.build.play;
    const config = configForWithApiOverride(profile.env.APP_VARIANT, 'https://local.example');

    expect(profile).toMatchObject({
      distribution: 'store',
      developmentClient: false,
      environment: 'production',
      credentialsSource: 'remote',
      autoIncrement: true,
      android: { buildType: 'app-bundle' },
    });
    expect(profile.android.gradleCommand).toBeUndefined();
    expect(easConfig.cli.appVersionSource).toBe('remote');
    expect(config.name).toBe('Delight');
    expect(config.android.package).toBe('com.orlandovillanueva.delight');
    expect(config.extra.apiUrl).toBe('https://mydelight.app');
    expect(profile.env.EXPO_PUBLIC_API_URL).toBe(config.extra.apiUrl);
    expect(config.android.versionCode).toBeUndefined();
  });

  it.each(['preview'])('uses EAS remote version increments for the %s APK', (profile) => {
    expect(easConfig.cli.appVersionSource).toBe('remote');
    expect(easConfig.build[profile]).toMatchObject({
      autoIncrement: true,
      distribution: 'internal',
      android: { buildType: 'apk' },
    });
  });

  it.each([
    ['preview', 'preview'],
    ['production', 'play'],
  ])('uses the %s EAS environment for the %s build', (environment, profile) => {
    expect(easConfig.build[profile].environment).toBe(environment);
  });

  it.each(['development', 'preview', 'production'])(
    'keeps %s valid while Google environment configuration is absent',
    (appVariant) => {
      const config = configForWithoutGoogle(appVariant);

      expect(config.extra.googleWebClientId).toBeUndefined();
      expect(config.plugins).not.toContain('react-native-nitro-google-signin');
    },
  );

  it.each(['development', 'preview', 'production'])('preserves Google configuration for %s', (appVariant) => {
    const config = configForWithGoogle(
      appVariant,
      'web-client.apps.googleusercontent.com',
      'com.googleusercontent.apps.ios-client',
    );

    expect(config.extra.googleWebClientId).toBe('web-client.apps.googleusercontent.com');
    expect(config.plugins).toContainEqual([
      'react-native-nitro-google-signin',
      { iosUrlScheme: 'com.googleusercontent.apps.ios-client' },
    ]);
  });
});
