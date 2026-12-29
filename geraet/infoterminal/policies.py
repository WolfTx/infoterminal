"""Richtlinien für den Browser im Kiosk.

Anders als Schalter beim Start gelten sie für alles, was im Browser aufgeht, auch für Fenster, an
die niemand gedacht hat. Namen und Werte stehen in den Richtlinien von Chromium 156
(components/policy/resources/templates/policy_definitions). Ob der Browser sie annimmt, zeigt
chrome://policy; dafür "chrome://*" kurz aus der Sperrliste nehmen. Unbekannte Namen übergeht er.
"""

from __future__ import annotations

import json
from typing import Any

from .settings import DeviceSettings, Ini, to_bool

# Wo der Browser sie sucht. Chromium aus dem Snap (Ubuntu) kennt nur den zweiten Ordner.
FOLDERS = {
    "Chromium": ("etc/chromium/policies/managed", "etc/chromium-browser/policies/managed"),
    "Google Chrome": ("etc/opt/chrome/policies/managed",),
    "Brave": ("etc/brave/policies/managed",),
    "Microsoft Edge": ("etc/opt/edge/policies/managed",),
}
FILE = "infoterminal.json"

# Bei allen Einstellungen für Berechtigungen (Default…Setting) heißt 2: gesperrt, ohne zu fragen.
_BLOCKED = 2

_FIXED: dict[str, Any] = {
    # Nichts holen, nichts ablegen, nichts drucken
    "DownloadRestrictions": 3,
    "DefaultAutomaticDownloadsSetting": _BLOCKED,
    "AllowFileSelectionDialogs": False,
    "PrintingEnabled": False,
    # Kein Blick hinter die Seite
    "DeveloperToolsAvailability": 2,
    "RemoteDebuggingAllowed": False,
    "ExtensionInstallBlocklist": ["*"],
    "BlockExternalExtensions": True,
    # Der Browser merkt sich nichts und bietet nichts an
    "PasswordManagerEnabled": False,
    "PasswordLeakDetectionEnabled": False,
    "AutofillSettings": [{"url_pattern": "*", "blocked_types": ["all"]}],
    "PaymentMethodQueryEnabled": False,
    "TranslateEnabled": False,
    "PromotionsEnabled": False,
    "FeedbackSurveysEnabled": False,
    "UserFeedbackAllowed": False,
    "DefaultBrowserSettingEnabled": False,
    "BookmarkBarEnabled": False,
    "EditBookmarksEnabled": False,
    # Kein Konto, kein zweites Profil, kein privates Fenster
    "BrowserSignin": 0,
    "SyncDisabled": True,
    "BrowserAddPersonEnabled": False,
    "BrowserGuestModeEnabled": False,
    "IncognitoModeAvailability": 1,
    # Kein Zugriff auf Geräte, Standort und Dateien
    "VideoCaptureAllowed": False,
    "AudioCaptureAllowed": False,
    "ScreenCaptureAllowed": False,
    "DefaultGeolocationSetting": _BLOCKED,
    "DefaultNotificationsSetting": _BLOCKED,
    "DefaultPopupsSetting": _BLOCKED,
    "DefaultWebUsbGuardSetting": _BLOCKED,
    "DefaultSerialGuardSetting": _BLOCKED,
    "DefaultWebHidGuardSetting": _BLOCKED,
    "DefaultWebBluetoothGuardSetting": _BLOCKED,
    "DefaultSensorsSetting": _BLOCKED,
    "DefaultIdleDetectionSetting": _BLOCKED,
    "DefaultLocalFontsSetting": _BLOCKED,
    "DefaultWindowManagementSetting": _BLOCKED,
    "DefaultClipboardSetting": _BLOCKED,
    "DefaultFileSystemReadGuardSetting": _BLOCKED,
    "DefaultFileSystemWriteGuardSetting": _BLOCKED,
    # Nur der eigene Server, nichts nebenher. Zertifikatssperren holt Chromium trotzdem; das lässt
    # sich nicht abschalten und schadet nicht.
    "ComponentUpdatesEnabled": False,
    "MetricsReportingEnabled": False,
    "DomainReliabilityAllowed": False,
    "UrlKeyedAnonymizedDataCollectionEnabled": False,
    "SafeBrowsingProtectionLevel": 0,
    "ChromeVariations": 2,
    "BrowserNetworkTimeQueriesEnabled": False,
    "AlternateErrorPagesEnabled": False,
    "SearchSuggestEnabled": False,
    "DefaultSearchProviderEnabled": False,
    "SpellCheckServiceEnabled": False,
    "NetworkPredictionOptions": 2,
    "DnsOverHttpsMode": "off",
    "BackgroundModeEnabled": False,
    "EnableMediaRouter": False,
    "GenAILocalFoundationalModelSettings": 1,
    "BuiltInAIAPIsEnabled": False,
}


def policies(settings: DeviceSettings, server: Ini) -> str:
    """Inhalt der Datei. Die Sperrliste betrifft nur, was als Seite aufgeht; was unsere Seite
    nachlädt, regelt deren Content-Security-Policy."""
    # Ohne den Teil hinter dem Fragezeichen: Mit einem neuen Zugangscode sperrte sich das Terminal sonst selbst aus.
    allowed = [settings.terminal_url().partition("?")[0], *_streams(server)]
    return json.dumps({
        # Der Stern allein erfasst chrome:// seit Fassung 147 nicht mehr.
        "URLBlocklist": ["*", "chrome://*", "chrome-untrusted://*", "devtools://*", "view-source:*", "file://*"],
        "URLAllowlist": allowed,
        **_FIXED,
    }, indent=2) + "\n"


def _streams(server: Ini) -> list[str]:
    """Die Ordner, in denen die Streams des Senders liegen."""
    television = server.get("fernsehen", {})
    try:
        if not to_bool(television.get("aktiv", "")):
            return []
    except ValueError:
        return []
    addresses = [value for key, value in television.items() if key.startswith("stream_") and value.startswith("https://")]
    return list(dict.fromkeys(address.rpartition("/")[0] + "/" for address in addresses))
