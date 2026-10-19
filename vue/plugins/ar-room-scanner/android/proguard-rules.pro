# ARCore's native bindings are reached reflectively from JNI.
-keep class com.google.ar.core.** { *; }
-dontwarn com.google.ar.core.**

# Capacitor finds @PluginMethod / @ActivityCallback / @PermissionCallback
# members by reflection, so the plugin class must survive shrinking.
-keep class com.simpleai.arroomscanner.ARRoomScannerPlugin { *; }
-keep class com.simpleai.arroomscanner.ARRoomScanActivity { *; }
