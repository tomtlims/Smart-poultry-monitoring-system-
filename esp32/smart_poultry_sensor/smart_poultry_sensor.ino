/*
 * Smart Poultry Monitoring - ESP32 Firmware
 * ------------------------------------------
 * Hardware:
 *   - ESP32 development board
 *   - DHT22 temperature/humidity sensor  -> GPIO 4 (data, 10k pull-up to VCC)
 *   - Buzzer (active buzzer)             -> GPIO 18
 *   - 5V single-channel relay module     -> GPIO 26 (IN)
 *       Relay COM/NO switch the 12V DC fan (0.30A).
 *
 * Behaviour:
 *   - Reads DHT22 every ~2 s (sensor minimum interval).
 *   - POSTs temperature + humidity JSON to the existing PHP API every ~10 s.
 *   - Fan demand = temperature OR humidity above threshold (hysteresis),
 *     thresholds synced from the API's fan_thresholds when online.
 *   - Fan mode AUTO / MANUAL_ON / MANUAL_OFF synced from the API's fan_mode.
 *   - Buzzer sounds on unacknowledged server alarms plus local
 *     temperature/humidity out-of-range alerts, and honours the server's
 *     "buzzer" / "buzzer_test" response flags.
 *   - Fan and buzzer control run locally in loop(), independent of WiFi/API.
 *
 * Arduino IDE libraries required:
 *   - "DHT sensor library"   by Adafruit
 *   - "Adafruit Unified Sensor" (installed automatically with the DHT lib)
 *   - "ArduinoJson"          by Benoit Blanchon
 */

#include <WiFi.h>
#include <HTTPClient.h>
#include <WiFiClient.h>
#include <ArduinoJson.h>
#include <DHT.h>
#include <string.h>

/* ============================ USER CONFIG ============================ */

// --- WiFi (set your credentials here) ---
const char* WIFI_SSID     = "TLIMS-WEBS";
const char* WIFI_PASSWORD = "YOUR_WIFI_PASSWORD";   // TODO: set your WiFi password before flashing

// --- Existing website API (do not change unless the site moves) ---
const char* API_HOST = "192.168.90.1";                  // WAMP machine IP on the LAN
const String API_PATH = "/smart-poultry-dev/api/sensor-data.php"; // must match the real folder name
const String DEVICE_ID  = "POULTRY-001";                 // must exist in the `devices` table
const String API_TOKEN  = "YOUR_API_TOKEN";          // must match Settings -> api_token

// --- Timing (milliseconds) ---
const unsigned long SENSOR_INTERVAL_MS = 2000;   // DHT22 needs >= ~2 s between reads
const unsigned long UPLOAD_INTERVAL_MS = 10000;  // POST to the website every 10 s
const unsigned long WIFI_RETRY_MS      = 15000;  // retry WiFi reconnect this often
const unsigned long API_RETRY_DELAY_MS = 3000;   // pause between API retry attempts
const int     API_MAX_RETRIES          = 2;      // extra attempts after the first failure

// --- GPIO pins (fixed by hardware wiring - do not change) ---
const uint8_t DHT_PIN    = 4;
const uint8_t BUZZER_PIN = 18;
const uint8_t RELAY_PIN  = 27;

const uint8_t DHT_TYPE = DHT22;

/* ===================== FAN / ALARM THRESHOLDS ======================== */
// Defaults match the website Settings (high_temperature=30, high_humidity=70).
// The API also sends fan_thresholds in every response, so these are updated
// to the configured values whenever the server is reachable; the defaults
// keep local control working before the first response / while offline.
//
// Temperature fan demand: ON at/above tempFanOn, OFF at/below tempFanOff.
// Humidity fan demand:    ON at/above humFanOn,   OFF at/below humFanOff.
// AUTO fan output = temp demand OR humidity demand (fan stays ON until BOTH clear).
float tempFanOn  = 30.0;   // degC
float tempFanOff = 28.0;   // degC
float humFanOn   = 70.0;   // %RH
float humFanOff  = 65.0;   // %RH  (high_humidity 70 - 5.0 fan recovery)

// Local buzzer operating ranges (fallback when offline; server alarms take
// priority whenever a response is received).
const float TEMP_LOW_LIMIT  = 18.0;  // degC
const float TEMP_HIGH_LIMIT = 30.0;  // degC
const float HUM_LOW_LIMIT   = 40.0;  // %RH
const float HUM_HIGH_LIMIT  = 70.0;  // %RH
const float TEMP_BUZZER_HYSTERESIS = 0.5;  // degC
const float HUM_BUZZER_HYSTERESIS  = 2.0;  // %RH

/* ======================== RELAY CONFIGURATION ========================= */
// IMPORTANT: 5V relay modules come in two flavours.
//   - Active-LOW  : relay energises when IN is pulled to GND (most common
//                   optocoupled modules with JD-VCC jumper).
//   - Active-HIGH : relay energises when IN is driven HIGH.
// Set this to match YOUR module. If unsure, set true first and test:
// the fan should turn ON when the temperature crosses the ON threshold.
// Relay drive stage: BC547 NPN low-side switch between GPIO and the
// module's active-LOW IN pin. GPIO HIGH -> transistor ON -> IN pulled LOW
// -> relay ON. So at the GPIO the fan is ACTIVE-HIGH: HIGH = fan ON.
// (The module itself is still active-LOW at its IN terminal.)
const bool RELAY_IS_ACTIVE_LOW = false;

// ESP32 GPIOs output 3.3V. Most 5V relay boards accept 3.3V on IN, but if
// the relay does not click at 3.3V, power the module from 5V/VIN and keep
// JD-VCC jumpered; a 3.3V->5V level shifter on IN is another option.

/* ============================= STATE ================================== */

DHT dht(DHT_PIN, DHT_TYPE);

bool     wifiConnected   = false;
bool     fanOn           = false;
bool     buzzerAlert     = false;   // local temperature out-of-range alert
bool     serverBuzzer    = false;   // "buzzer" flag from the last API response
bool     alarmEnabled    = true;    // "alarm_enabled" from the last API response
bool     temperatureAlarm = false;  // "temperature_alarm" from the last API response
bool     humidityAlarm   = false;   // "humidity_alarm" from the last API response
bool     environmentalAlarm = false;// "environmental_alarm" from the last API response
bool     serverAlarmSilenced = false;// alarm active but acknowledged (buzzer muted)
String   fanMode           = "AUTO"; // AUTO | MANUAL_ON | MANUAL_OFF (from API)
bool     tempFanDemand     = false;  // temperature ventilation demand (hysteresis)
bool     humFanDemand      = false;  // humidity ventilation demand (hysteresis)
String   fanDemandLabel    = "NONE"; // NONE | TEMP | HUMIDITY | BOTH (reported to API)
bool     fanTestActive     = false;  // 5 s relay test in progress
unsigned long fanTestEnd   = 0;      // millis() when the test ends
String   fanTestStatus     = "IDLE"; // IDLE | RUNNING | COMPLETED (reported to API)
bool     buzzerTestReq   = false;   // one-shot "buzzer_test" request from the API
bool     buzzerOutputOn  = false;   // last level written to the buzzer pin
unsigned long buzzerTestUntil = 0;  // millis() until which the test beep runs

float    lastTemp        = NAN;
float    lastHumidity    = NAN;
int      dhtFailCount    = 0;
int      apiFailCount    = 0;
bool     haveValidReading = false;

unsigned long lastSensorRead = 0;
unsigned long lastUpload     = 0;
unsigned long lastWifiRetry  = 0;
unsigned long lastStatusPrint = 0;
int          apiRetriesLeft = 0;        // retries remaining for the current upload
unsigned long nextApiRetryAt = 0;       // millis() when the next retry may run

/* =========================== HELPERS ================================= */

// Drive the relay pin according to the module's active level.
void setFan(bool on)
{
    bool pinLevel = RELAY_IS_ACTIVE_LOW ? !on : on;
    digitalWrite(RELAY_PIN, pinLevel ? HIGH : LOW);
    fanOn = on;
    Serial.printf("[FAN] %s (GPIO%d=%s, relay %s)\n",
                  on ? "ON " : "OFF",
                  RELAY_PIN,
                  pinLevel ? "HIGH" : "LOW",
                  RELAY_IS_ACTIVE_LOW ? "active-LOW" : "active-HIGH");
}

// Active buzzer: driven ON/OFF with a plain digital output. No PWM/LEDC
// is required, so tone()/noTone() are deliberately not used (they caused
// "LEDC is not initialized" errors on this core).
void setBuzzer(bool on)
{
    if (on == buzzerOutputOn) {
        return;  // already in the requested state - avoid redundant writes
    }
    buzzerOutputOn = on;
    digitalWrite(BUZZER_PIN, on ? HIGH : LOW);
    Serial.printf("[BUZZER] %s\n", on ? "ON" : "OFF");
}

void updateBuzzerOutput()
{
    // Automatic environmental alarms take priority: while the server reports
    // an unacknowledged alarm (or the local temperature alert is active and
    // not acknowledged/silenced server-side) the buzzer stays ON continuously
    // and the manual dashboard test beep is suppressed.
    bool automaticAlarm = serverBuzzer || (buzzerAlert && !serverAlarmSilenced);
    bool testBeep = !automaticAlarm && (millis() < buzzerTestUntil);
    setBuzzer(automaticAlarm || testBeep);
}

void connectWiFi()
{
    if (WiFi.status() == WL_CONNECTED) {
        wifiConnected = true;
        return;
    }

    Serial.printf("[WiFi] Connecting to '%s'...\n", WIFI_SSID);
    WiFi.mode(WIFI_STA);
    WiFi.setSleep(false);   // disable modem sleep - prevents intermittent latency/read timeouts
    WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

    // Wait up to 15 s for association.
    unsigned long start = millis();
    while (WiFi.status() != WL_CONNECTED && millis() - start < 15000) {
        delay(500);
        Serial.print(".");
    }
    Serial.println();

    if (WiFi.status() == WL_CONNECTED) {
        wifiConnected = true;
        Serial.printf("[WiFi] Connected. IP: %s\n", WiFi.localIP().toString().c_str());
    } else {
        wifiConnected = false;
        Serial.println("[WiFi] Connection failed - will retry. Local fan/buzzer control continues.");
    }
}

// POST one JSON reading to the existing API.
// Returns:  1 = success (HTTP 200)
//           0 = transport failure (connect/timeout) - safe to retry
//          -1 = non-retryable (no WiFi or HTTP error status) - do NOT retry,
//               the server may already have processed the request
int sendReading(float temperature, float humidity)
{
    if (WiFi.status() != WL_CONNECTED) {
        return -1;
    }

    HTTPClient http;
    String url = String("http://") + API_HOST + API_PATH;
    http.begin(url);
    http.addHeader("Content-Type", "application/json");
    http.addHeader("X-API-Key", API_TOKEN);   // API accepts X-API-Key / X-API-Token / Bearer
    http.setTimeout(8000);

    // Extra fields (fan_status, temperature_alert) are ignored by the
    // current API but are forwarded for future use; required fields only.
    JsonDocument doc;
    doc["device_id"]          = DEVICE_ID;
    doc["temperature"]        = temperature;
    doc["humidity"]           = humidity;
    doc["fan_status"]         = fanOn ? "ON" : "OFF";
    doc["fan_mode"]           = fanMode;
    doc["fan_demand"]         = fanDemandLabel;
    doc["fan_test_status"]    = fanTestStatus;
    doc["fan_test_active"]    = fanTestActive;
    doc["buzzer_output"]      = buzzerOutputOn;
    doc["buzzer_test_active"] = (millis() < buzzerTestUntil);
    doc["temperature_alert"]  = buzzerAlert;

    String body;
    serializeJson(doc, body);

    int httpCode = http.POST(body);
    String response = http.getString();
    http.end();

    if (httpCode <= 0) {
        // No HTTP response at all: TCP connect failed or the read timed out.
        apiFailCount++;
        String err = http.errorToString(httpCode);
        Serial.printf("[API] POST %s FAILED - %s (attempt #%d)\n",
                      url.c_str(), err.c_str(), apiFailCount);
        if (err.indexOf("Timeout") >= 0 || err.indexOf("timeout") >= 0) {
            Serial.println("[API] Hint: connection opened but the server did not respond in time - "
                           "WAMP Apache/PHP/MySQL may be slow. Retrying automatically.");
        } else {
Serial.print("[API] Hint: check that WAMP Apache is running, the PC IP is still ");
Serial.print(API_HOST);
Serial.println(", and Windows Firewall allows port 80.");
        }
        if (apiFailCount % 10 == 0) {
            Serial.printf("[API] Still unreachable after %d attempts. Local fan/buzzer control continues.\n",
                          apiFailCount);
        }
        return 0;   // transport failure - request likely never reached the server
    }

    apiFailCount = 0;
    Serial.printf("[API] POST %s -> HTTP %d  %s\n", url.c_str(), httpCode,
                  response.length() > 300 ? response.substring(0, 300).c_str() : response.c_str());

    if (httpCode != 200) {
        // HTTP-level error (404, 401, 500 ...): the server was reached.
        Serial.printf("[API] Server rejected the request (HTTP %d). Check API path and X-API-Key token.\n",
                      httpCode);
        return -1;  // server responded - do not retry (avoids duplicate DB rows)
    }

    // Parse the server alarm flags. The API computes buzzer =
    // alarm_enabled && environmental_alarm; we also keep the individual
    // fields for serial diagnostics. The buzzer therefore activates
    // automatically whenever a temperature OR humidity alarm is active and
    // the alarm system is enabled - no dashboard action required.
    JsonDocument res;
    if (!deserializeJson(res, response)) {
        bool prevEnvAlarm = environmentalAlarm;
        alarmEnabled       = res["alarm_enabled"] | true;
        temperatureAlarm   = res["temperature_alarm"] | false;
        humidityAlarm      = res["humidity_alarm"] | false;
        environmentalAlarm = res["environmental_alarm"] | false;
        // "buzzer" is true only for UNACKNOWLEDGED environmental alarms.
        // When an alarm is acknowledged the API returns buzzer=false while
        // environmental_alarm stays true - that combination means "silenced".
        serverBuzzer       = res["buzzer"] | false;
        serverAlarmSilenced = environmentalAlarm && !serverBuzzer;

        if (environmentalAlarm != prevEnvAlarm) {
            Serial.printf("[ALARM] environmental_alarm -> %s (temperature_alarm=%d, humidity_alarm=%d, alarm_enabled=%d)\n",
                          environmentalAlarm ? "ACTIVE" : "CLEARED",
                          temperatureAlarm ? 1 : 0,
                          humidityAlarm ? 1 : 0,
                          alarmEnabled ? 1 : 0);
        }
        if (res["buzzer_test"] | false) {
            buzzerTestReq = true;
            buzzerTestUntil = millis() + 3000;  // short confirmation beep
            Serial.println("[API] Buzzer test requested by dashboard.");
        }

        // Fan command + thresholds synced from the website Settings.
        const char* mode = res["fan_mode"] | "AUTO";
        if (strcmp(mode, "AUTO") == 0 || strcmp(mode, "MANUAL_ON") == 0 || strcmp(mode, "MANUAL_OFF") == 0) {
            if (fanMode != mode) {
                fanMode = mode;
                Serial.printf("[FAN] Mode changed to %s (from dashboard)\n", fanMode.c_str());
            }
        }
        // Fan test command from the dashboard: run a non-blocking 5 s relay
        // test. Overlapping commands are ignored; the server also rejects
        // stale requests older than 60 s before sending this flag.
        if (res["fan_test"] | false) {
            if (!fanTestActive) {
                fanTestActive = true;
                fanTestEnd = millis() + 5000;
                fanTestStatus = "RUNNING";
                Serial.println("[FAN] Test started: relay ON for 5 s (GPIO26).");
            } else {
                Serial.println("[FAN] Test command ignored - a test is already running.");
            }
        }
        JsonVariantConst ft = res["fan_thresholds"];
        if (ft.is<JsonObjectConst>()) {
            tempFanOn  = ft["temp_on"]  | tempFanOn;
            tempFanOff = ft["temp_off"] | tempFanOff;
            humFanOn   = ft["hum_on"]   | humFanOn;
            humFanOff  = ft["hum_off"]  | humFanOff;
        }
    }
    return 1;
}

/* ============================ SETUP ================================== */

void setup()
{
    // Relay safe state FIRST - before Serial/delay. CRITICAL ORDER: on ESP32
    // the GPIO output latch powers up LOW, so pinMode(OUTPUT) alone would
    // drive GPIO26 LOW for an instant and click the active-LOW relay.
    // digitalWrite() while still an input presets the latch to HIGH first.
    // Safe state = fan OFF. With the NPN stage (RELAY_IS_ACTIVE_LOW=false)
    // OFF is GPIO LOW; preset the latch LOW while the pin is still high-Z.
    digitalWrite(RELAY_PIN, RELAY_IS_ACTIVE_LOW ? HIGH : LOW);
    pinMode(RELAY_PIN, OUTPUT);      // now drives the safe level immediately

    Serial.begin(115200);
    delay(500);
    Serial.println("\n=== Smart Poultry Monitor - ESP32 ===");

    digitalWrite(BUZZER_PIN, LOW);   // preset latch LOW before switching to output
    pinMode(BUZZER_PIN, OUTPUT);     // ensure buzzer is silent at boot
    setFan(false);          // fan OFF at boot (safe default; writes HIGH again)
    setBuzzer(false);

    dht.begin();
    Serial.printf("[SENSOR] DHT22 on GPIO%d, relay on GPIO%d (%s), buzzer on GPIO%d\n",
                  DHT_PIN, RELAY_PIN,
                  RELAY_IS_ACTIVE_LOW ? "active-LOW" : "active-HIGH", BUZZER_PIN);
    Serial.printf("[THRESHOLDS] Fan temp ON >= %.1f C / OFF <= %.1f C | hum ON >= %.1f %% / OFF <= %.1f %% | Buzzer temp %.1f-%.1f C, hum %.1f-%.1f %%\n",
                  tempFanOn, tempFanOff, humFanOn, humFanOff,
                  TEMP_LOW_LIMIT, TEMP_HIGH_LIMIT, HUM_LOW_LIMIT, HUM_HIGH_LIMIT);

    connectWiFi();
}

/* ============================= LOOP ================================== */

void loop()
{
    unsigned long now = millis();

    // --- 1. Read the DHT22 (non-blocking schedule) ---
    if (now - lastSensorRead >= SENSOR_INTERVAL_MS) {
        lastSensorRead = now;
        float t = dht.readTemperature();
        float h = dht.readHumidity();

        if (isnan(t) || isnan(h)) {
            dhtFailCount++;
            // Log every failure; also a periodic summary so the monitor is not flooded.
            Serial.printf("[SENSOR] DHT22 read failed (#%d) - keeping last good values, no data sent.\n",
                          dhtFailCount);
        } else {
            if (dhtFailCount > 0) {
                Serial.printf("[SENSOR] DHT22 recovered after %d failed reads.\n", dhtFailCount);
            }
            dhtFailCount = 0;
            lastTemp = t;
            lastHumidity = h;
            haveValidReading = true;
            Serial.printf("[SENSOR] Temp %.1f C | Humidity %.1f %%\n", t, h);
        }
    }

    // --- 2. Automatic fan demand with hysteresis (runs locally, no WiFi needed) ---
    // AUTO FAN ON  = temperature demand OR humidity demand
    // AUTO FAN OFF = both demands cleared
    // MANUAL_ON forces ON, MANUAL_OFF forces OFF (alarm/buzzer unaffected).
    if (haveValidReading) {
        tempFanDemand = tempFanDemand
            ? (lastTemp > tempFanOff)
            : (lastTemp >= tempFanOn);
        humFanDemand = humFanDemand
            ? (lastHumidity > humFanOff)
            : (lastHumidity >= humFanOn);

        // --- Fan test expiry: non-blocking, restores normal control at once ---
        if (fanTestActive && now >= fanTestEnd) {
            fanTestActive = false;
            fanTestStatus = "COMPLETED";
            Serial.println("[FAN] Test completed - restoring normal fan control.");
        }

        bool autoDemand = tempFanDemand || humFanDemand;
        fanDemandLabel = !autoDemand ? "NONE"
                        : (tempFanDemand && humFanDemand) ? "BOTH"
                        : (tempFanDemand ? "TEMP" : "HUMIDITY");

        // During the 5 s test the relay is forced ON regardless of mode;
        // ventilation demand/mode take over again the moment it ends.
        bool desiredFan = fanTestActive ? true
                        : (fanMode == "MANUAL_ON") ? true
                        : (fanMode == "MANUAL_OFF") ? false
                        : autoDemand;
        if (desiredFan != fanOn) {
            setFan(desiredFan);
            Serial.printf("[FAN] demand temp=%d hum=%d auto=%d mode=%s\n",
                          tempFanDemand ? 1 : 0, humFanDemand ? 1 : 0,
                          autoDemand ? 1 : 0, fanMode.c_str());
        }

        // --- 3. Local buzzer alerts for temperature/humidity outside range ---
        static bool tempAlarmActive = false;
        static bool humAlarmActive = false;
        bool tempOutOfRange = tempAlarmActive
            ? (lastTemp < TEMP_LOW_LIMIT + TEMP_BUZZER_HYSTERESIS ||
               lastTemp > TEMP_HIGH_LIMIT - TEMP_BUZZER_HYSTERESIS)
            : (lastTemp < TEMP_LOW_LIMIT || lastTemp > TEMP_HIGH_LIMIT);
        bool humOutOfRange = humAlarmActive
            ? (lastHumidity < HUM_LOW_LIMIT + HUM_BUZZER_HYSTERESIS ||
               lastHumidity > HUM_HIGH_LIMIT - HUM_BUZZER_HYSTERESIS)
            : (lastHumidity < HUM_LOW_LIMIT || lastHumidity > HUM_HIGH_LIMIT);
        if (tempOutOfRange != tempAlarmActive) {
            tempAlarmActive = tempOutOfRange;
            Serial.printf("[ALERT] Temperature %s normal range (%.1f C, limits %.1f-%.1f C)\n",
                          tempAlarmActive ? "OUTSIDE" : "back INSIDE",
                          lastTemp, TEMP_LOW_LIMIT, TEMP_HIGH_LIMIT);
        }
        if (humOutOfRange != humAlarmActive) {
            humAlarmActive = humOutOfRange;
            Serial.printf("[ALERT] Humidity %s normal range (%.1f %%, limits %.1f-%.1f %%)\n",
                          humAlarmActive ? "OUTSIDE" : "back INSIDE",
                          lastHumidity, HUM_LOW_LIMIT, HUM_HIGH_LIMIT);
        }
        buzzerAlert = tempAlarmActive || humAlarmActive;
    }

    // --- 4. Refresh the buzzer output (local alert + server buzzer + test beep) ---
    updateBuzzerOutput();

    // --- 4b. Periodic debug status (every 5 s) ---
    // Includes actual GPIO read-backs so the physical pin state can be
    // compared against the software variables (fanOut / buzzerOut).
    // Active-LOW relay: GPIO26 LOW = relay ON, HIGH = relay OFF.
    // Buzzer: GPIO18 HIGH = sounding, LOW = silent.
    if (now - lastStatusPrint >= 5000) {
        lastStatusPrint = now;
        int relayLevel = digitalRead(RELAY_PIN);
        int buzzerLevel = digitalRead(BUZZER_PIN);
        const char* expectedRelay = fanOn ? "LOW" : "HIGH";
        const char* expectedBuzzer = buzzerOutputOn ? "HIGH" : "LOW";
        Serial.printf("[STATUS] T=%.1fC H=%.1f%% | tempAlarm=%d humAlarm=%d envAlarm=%d silenced=%d | "
                      "fanDemand t=%d h=%d mode=%s fanOut=%s | buzzerOut=%s\n",
                      lastTemp, lastHumidity,
                      temperatureAlarm ? 1 : 0, humidityAlarm ? 1 : 0,
                      environmentalAlarm ? 1 : 0, serverAlarmSilenced ? 1 : 0,
                      tempFanDemand ? 1 : 0, humFanDemand ? 1 : 0,
                      fanMode.c_str(), fanOn ? "ON" : "OFF",
                      buzzerOutputOn ? "ON" : "OFF");
        Serial.printf("[GPIO] GPIO26=%s (expect %s for fanOut=%s) | GPIO18=%s (expect %s for buzzerOut=%s)\n",
                      relayLevel == LOW ? "LOW" : "HIGH", expectedRelay, fanOn ? "ON" : "OFF",
                      buzzerLevel == LOW ? "LOW" : "HIGH", expectedBuzzer, buzzerOutputOn ? "ON" : "OFF");
    }

    // --- 5. WiFi keep-alive / reconnect ---
    if (WiFi.status() != WL_CONNECTED) {
        wifiConnected = false;
        if (now - lastWifiRetry >= WIFI_RETRY_MS) {
            lastWifiRetry = now;
            connectWiFi();
        }
    } else {
        wifiConnected = true;
    }

    // --- 6. Upload reading to the website API ---
    // Retry state machine: at most one request is ever in flight (HTTPClient
    // is synchronous, so a request can never overlap the next one). Retries
    // are spaced API_RETRY_DELAY_MS apart and capped at API_MAX_RETRIES, so a
    // dead server cannot stall the loop. Fan/buzzer/sensor logic above always
    // runs between attempts.
    if (haveValidReading) {
        bool attemptNow = false;
        if (apiRetriesLeft > 0) {
            if (now >= nextApiRetryAt) {
                attemptNow = true;
            }
        } else if (now - lastUpload >= UPLOAD_INTERVAL_MS) {
            lastUpload = now;
            apiRetriesLeft = API_MAX_RETRIES;
            attemptNow = true;
        }

        if (attemptNow && WiFi.status() == WL_CONNECTED) {
            int result = sendReading(lastTemp, lastHumidity);
            if (result == 1) {
                apiRetriesLeft = 0;   // success - wait for the next interval
            } else if (result == 0 && apiRetriesLeft > 0) {
                apiRetriesLeft--;
                if (apiRetriesLeft > 0) {
                    nextApiRetryAt = now + API_RETRY_DELAY_MS;
                    Serial.printf("[API] Retry in %d ms (%d attempt%s left)\n",
                                  API_RETRY_DELAY_MS, apiRetriesLeft,
                                  apiRetriesLeft == 1 ? "" : "s");
                } else {
                    Serial.println("[API] Upload cycle failed - next scheduled upload continues normally.");
                }
            } else {
                // HTTP error or unexpected result: do not retry this cycle.
                apiRetriesLeft = 0;
            }
        } else if (attemptNow) {
            // WiFi dropped between scheduling and the attempt: consume the slot
            // quietly; the normal interval will pick up again once reconnected.
            apiRetriesLeft = 0;
        }
    }

    delay(50);  // yield; everything above is millis()-scheduled
}
