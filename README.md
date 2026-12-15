# Smart Poultry House Monitoring System

A responsive IoT dashboard and PHP/MySQL backend for monitoring poultry-house temperature and humidity using an ESP32 and DHT22 sensor.

## Features

- Responsive dashboard for desktop, tablet, and mobile devices
- Live monitoring page with automatic refresh capability
- Historical data table with filters, pagination, and CSV export
- Alerts generation for high/low temperature and humidity
- Device/system status overview
- Admin login and protected dashboard pages
- Settings screen for configurable thresholds
- REST API to accept sensor readings from the ESP32
- Chart.js temperature and humidity trends

## Project structure

- /smart-poultry
  - /api
  - /config
  - /css
  - /js
  - /dashboard
  - /includes
  - /database
  - /esp32/smart_poultry_sensor
  - index.php
  - login.php
  - logout.php
  - README.md

## Requirements

- XAMPP / WAMP / Apache + PHP + MySQL
- PHP 8+
- MySQL 5.7+
- Modern browser

## Installation

1. Copy the project folder into your local web server directory:
   - XAMPP: C:\xampp\htdocs\smart-poultry
   - WAMP: C:\wamp64\www\smart-poultry

2. Start Apache and MySQL.

3. Create the database schema:
   - Open phpMyAdmin
   - Import the file: database/schema.sql
   - or run: php database/setup.php from the project root

4. Update database credentials in config/db.php if required.

5. Open the login page in the browser:
   - http://localhost/smart-poultry/login.php

## Default login

- Username: admin
- Password: admin123

## ESP32 API usage

Send HTTP POST requests with a JSON body to:

- Browser/local test: http://localhost/smart-poultry/api/sensor-data.php
- ESP32 on the LAN: http://192.168.120.67/smart-poultry/api/sensor-data.php

Example JSON payload:

```json
{
  "device_id": "POULTRY-001",
  "temperature": 28.5,
  "humidity": 55
}
```

Example with API key header:

```bash
curl -X POST http://localhost/smart-poultry/api/sensor-data.php \
  -H "Content-Type: application/json" \
  -H "X-API-Key: YOUR_API_TOKEN" \
  -d '{"device_id":"POULTRY-001","temperature":28.5,"humidity":55}'
```

## ESP32 firmware

Open `esp32/smart_poultry_sensor` in Arduino IDE and install the `DHT sensor library`. Set `WIFI_PASSWORD`, and update `API_TOKEN` if the token was changed in Settings. Wiring: DHT22 `DATA` to GPIO4, `VCC` to 3.3V or 5V, `GND` to GND, with a 4.7k-10k pull-up resistor from `DATA` to `VCC`. The sketch POSTs JSON to the API every 10 seconds.

## Monitoring thresholds

Temperature categories (configurable in Settings):
- Below 18°C → COLD
- 18°C to 29.9°C → NORMAL
- 30°C to 34.9°C → WARM
- 35°C and above → HIGH

Humidity categories (configurable in Settings):
- Below 40% → LOW
- 40% to 60% → NORMAL
- Above 60% → HIGH

These thresholds are project-defined monitoring ranges only and are not universal poultry-health standards.

## Notes

- The prototype is advisory only and does not operate physical actuators such as fans or heaters.
- The architecture is designed so that future actuators can be integrated.
- Database credentials are kept on the server-side and are not exposed in frontend JavaScript.
