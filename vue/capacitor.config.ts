import { CapacitorConfig } from '@capacitor/cli';

const config: CapacitorConfig = {
  appId: "com.simpleai.app",
  appName: "inspectoAI",
  webDir: "./public",
  bundledWebRuntime: false,
  //loggingBehavior: 'none', // כיבוי לוגים של Capacitor
  plugins: {
    CapacitorSQLite: {
      iosDatabaseLocation: 'Library/CapacitorDatabase',
      iosIsEncryption: false,
      iosKeychainPrefix: 'SimpleAI',
      iosBiometric: {
        biometricAuth: false,
        biometricTitle: 'Biometric login'
      },
      androidIsEncryption: false,
      androidBiometric: {
        biometricAuth: false,
        biometricTitle: 'Biometric login',
        biometricSubTitle: 'Log in using biometric'
      }
    },
    SplashScreen: {
      launchShowDuration: 2000,
      launchAutoHide: true,
      backgroundColor: '#FFFFFFFF',
      androidSplashResourceName: 'splash',
      androidScaleType: 'CENTER_INSIDE',
      showSpinner: false,
      splashImmersive: true,
      splashFullScreen: true,
    },
    Keyboard: {
      resize: 'body', // ⭐ שונה מ-'none' ל-'body' - מאפשר גלילה טבעית!
      style: 'dark'
    },
    SocialLogin: {
      providers: {
        google: true,
        apple: true,
        facebook: false,
        twitter: false,
      },
    },
    // PushNotifications: {
    //   presentationOptions: ["badge", "sound", "alert"]
    // }
  },
  server: {
    androidScheme: 'https',
    cleartext: true, // מאפשר טעינה משרת dev ללא SSL (אם אתה מפתח על dev.ticket-hub.online)
  },
  android: {
    appendUserAgent: " Chrome/120.0.0.0"   // ⭐ חשוב ל-Google Login
  },
  assets: {
    icon: 'assets/icon.png',
    splash: 'assets/splash.png'
  }
};

export default config;
