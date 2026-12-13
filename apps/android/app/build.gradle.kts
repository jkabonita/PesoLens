plugins { id("com.android.application"); id("org.jetbrains.kotlin.android") }
android {
    namespace = "ph.pesolens.app"
    compileSdk = 35
    defaultConfig {
        applicationId = "ph.pesolens.app"
        minSdk = 26
        targetSdk = 35
        versionCode = System.getenv("PESOLENS_VERSION_CODE")?.toIntOrNull() ?: 1
        versionName = "1.0.0"
    }
    signingConfigs {
        create("distribution") {
            val keyPath = System.getenv("PESOLENS_KEYSTORE_PATH")
            if (!keyPath.isNullOrBlank()) {
                storeFile = file(keyPath)
                storePassword = System.getenv("PESOLENS_KEYSTORE_PASSWORD")
                keyAlias = "pesolens"
                keyPassword = System.getenv("PESOLENS_KEYSTORE_PASSWORD")
            }
        }
    }
    buildTypes {
        release {
            isMinifyEnabled = false
            signingConfig = signingConfigs.getByName("distribution")
        }
    }
    compileOptions { sourceCompatibility = JavaVersion.VERSION_17; targetCompatibility = JavaVersion.VERSION_17 }
    kotlinOptions { jvmTarget = "17" }
}
