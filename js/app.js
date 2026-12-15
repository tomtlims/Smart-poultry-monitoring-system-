document.addEventListener('DOMContentLoaded', function () {
  const mobileMenuBtn = document.getElementById('mobileMenuBtn');
  const sidebar = document.getElementById('sidebar');

  if (mobileMenuBtn && sidebar) {
    mobileMenuBtn.addEventListener('click', function () {
      sidebar.classList.toggle('open');
    });
  }

  const body = document.body;
  const apiUrl = body.dataset.apiUrl;
  const chartApiUrl = body.dataset.chartApiUrl;
  const alarmsApiUrl = body.dataset.alarmsApiUrl;
  const configuredRefresh = parseInt(body.dataset.refreshInterval || '7000', 10) || 7000;
  const livePollMs = Math.min(10000, Math.max(5000, configuredRefresh));

  function setText(id, value) {
    const element = document.getElementById(id);
    if (element) element.textContent = value;
  }

  function setBadge(id, text, badgeClass) {
    const element = document.getElementById(id);
    if (element) {
      element.textContent = text;
      element.className = 'status-badge ' + (badgeClass || 'secondary');
    }
  }

  const temperatureCtx = document.getElementById('temperatureChart');
  const humidityCtx = document.getElementById('humidityChart');

  if (temperatureCtx && humidityCtx && chartApiUrl) {
    const charts = {
      temperature: new Chart(temperatureCtx, {
        type: 'line',
        data: { labels: [], datasets: [{ label: 'Temperature (°C)', data: [], borderColor: '#2d8c60', backgroundColor: 'rgba(45, 140, 96, 0.12)', fill: true, tension: 0.35, pointRadius: 2 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: false } } }
      }),
      humidity: new Chart(humidityCtx, {
        type: 'line',
        data: { labels: [], datasets: [{ label: 'Humidity (%)', data: [], borderColor: '#2d6cdf', backgroundColor: 'rgba(45, 108, 223, 0.12)', fill: true, tension: 0.35, pointRadius: 2 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { min: 0, max: 100 } } }
      })
    };

    let activeChartRange = '1h';

    function setChartStatus(id, text) {
      const element = document.getElementById(id);
      if (element) element.textContent = text;
    }

    async function loadChartData(range, silent) {
      if (!silent) {
        setChartStatus('temperatureChartStatus', 'Updating…');
        setChartStatus('humidityChartStatus', 'Updating…');
      }
      try {
        const response = await fetch(chartApiUrl + '?range=' + encodeURIComponent(range) + '&limit=400', { cache: 'no-store' });
        const payload = await response.json();
        if (!payload.success) throw new Error(payload.message || 'Chart data failed');
        charts.temperature.data.labels = payload.temperature.labels;
        charts.temperature.data.datasets[0].data = payload.temperature.values;
        charts.humidity.data.labels = payload.humidity.labels;
        charts.humidity.data.datasets[0].data = payload.humidity.values;
        charts.temperature.update();
        charts.humidity.update();
        setChartStatus('temperatureChartStatus', 'Live');
        setChartStatus('humidityChartStatus', 'Live');
      } catch (error) {
        setChartStatus('temperatureChartStatus', silent ? 'Retrying…' : 'Update failed');
        setChartStatus('humidityChartStatus', silent ? 'Retrying…' : 'Update failed');
        console.error('Unable to load chart data', error);
      }
    }

    document.querySelectorAll('.range-btn').forEach(function (button) {
      button.addEventListener('click', function () {
        document.querySelectorAll('.range-btn').forEach(function (btn) { btn.classList.remove('active'); });
        this.classList.add('active');
        activeChartRange = this.dataset.range;
        loadChartData(activeChartRange, false);
      });
    });

    loadChartData(activeChartRange, false);
    window.setInterval(function () { loadChartData(activeChartRange, true); }, livePollMs);
  }

  async function loadLatestReading() {
    if (!apiUrl) return;
    try {
      const response = await fetch(apiUrl, { cache: 'no-store' });
      const payload = await response.json();
      if (!payload.success) return;

      if (document.getElementById('liveTemperature')) {
        setText('liveTemperature', payload.temperature_display);
        setText('liveTemperatureCategory', payload.temperature_category);
        setText('liveHumidity', payload.humidity_display);
        setText('liveHumidityCategory', payload.humidity_category);
        setText('liveLastUpdate', payload.last_update);
        setText('liveSensorStatus', payload.sensor_status);
        setText('liveSensorStatusMessage', payload.sensor_status_message);
        setText('liveConnectionStatus', payload.connection_status || payload.sensor_status);
        setText('liveEnvironmentalStatus', payload.environmental_status);
        setText('liveEnvironmentalMessage', payload.environmental_message);
      }

      if (document.getElementById('dashboardTemperature')) {
        setText('dashboardTemperature', payload.temperature_display);
        setBadge('dashboardTemperatureCategory', payload.temperature_category, payload.temperature_badge_class);
        setText('dashboardHumidity', payload.humidity_display);
        setBadge('dashboardHumidityCategory', payload.humidity_category, payload.humidity_badge_class);
        setText('dashboardSensorStatus', payload.sensor_status);
        setBadge('dashboardSensorStatusBadge', payload.sensor_status, payload.sensor_badge_class);
        setText('dashboardSensorLastData', payload.has_data ? 'Last data: ' + payload.last_update : 'No readings yet');
        setText('dashboardOverallStatus', payload.environmental_status);
        setText('dashboardOverallMessage', payload.environmental_message);
        setText('activeAlarmPill', 'Active alarms: ' + (payload.active_alarm_count || 0));
        deviceDiagnostics = {
          fan_status: payload.fan_status,
          buzzer_status: payload.buzzer_status,
          fan_demand: payload.fan_demand,
          buzzer_test_active: payload.buzzer_test_active,
          fan_test_status: payload.fan_test_status
        };
        deviceOnline = payload.connection_status !== 'OFFLINE' && payload.sensor_status !== 'OFFLINE';
        updateDiagnosticsPanel();
        updateFanTestStatus();

        const overviewPanel = document.getElementById('overviewPanel');
        if (overviewPanel && payload.overview_class) overviewPanel.className = 'overview-panel ' + payload.overview_class;
      }
    } catch (error) {
      console.error('Unable to load latest reading', error);
    }
  }

  let activeAlarmCount = 0;
  let autoAlarmActive = false;   // true only while an UNACKNOWLEDGED alarm sounds the buzzer
  let fanMode = 'AUTO';
  let deviceDiagnostics = {};
  let diagAlarmState = {};
  let fanTestRunning = false;
  let fanTestEndTime = 0;
  let fanTestTimer = null;
  let deviceOnline = true;

  function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (ch) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
    });
  }

  function alarmLabel(alarm) {
    return escapeHtml(String(alarm.alarm_type || '').replace(/_/g, ' ').toLowerCase().replace(/\b\w/g, function (c) { return c.toUpperCase(); }));
  }

  function metricText(alarm) {
    if (alarm.metric_value === null || alarm.metric_value === undefined) return '—';
    const unit = alarm.category === 'TEMPERATURE' ? '°C' : (alarm.category === 'HUMIDITY' ? '%' : 's');
    return Number(alarm.metric_value).toFixed(1) + unit;
  }

  function thresholdText(alarm) {
    if (alarm.threshold === null || alarm.threshold === undefined) return '—';
    const unit = alarm.category === 'TEMPERATURE' ? '°C' : (alarm.category === 'HUMIDITY' ? '%' : 's');
    return Number(alarm.threshold).toFixed(1) + unit;
  }

  function alarmReasonLabel(alarm) {
    return String(alarm.alarm_type || '').replace(/_/g, ' ').toLowerCase().replace(/\b\w/g, function (c) { return c.toUpperCase(); });
  }

  // Environmental (temperature/humidity) alarms drive the ESP32 buzzer
  // automatically. ACTIVE (unacknowledged) alarms sound the buzzer;
  // ACKNOWLEDGED alarms stay visible as warnings with the buzzer silenced.
  // The manual test button is disabled only while the buzzer is actively
  // sounding an automatic alarm - it works independently of acknowledgement.
  function updateAutomaticAlarmState(environmentalAlarms) {
    const unacknowledged = environmentalAlarms.filter(function (alarm) {
      return alarm.status === 'ACTIVE';
    });
    autoAlarmActive = unacknowledged.length > 0;
    diagAlarmState = {
      temp: environmentalAlarms.some(function (a) { return a.category === 'TEMPERATURE'; }),
      humidity: environmentalAlarms.some(function (a) { return a.category === 'HUMIDITY'; }),
      env: environmentalAlarms.length > 0,
      ack: unacknowledged.length > 0 ? 'ACTIVE' : (environmentalAlarms.length > 0 ? 'ACKNOWLEDGED' : 'NONE')
    };

    const banner = document.getElementById('automaticAlarmBanner');
    if (banner) {
      const reasons = environmentalAlarms.map(alarmReasonLabel).join(', ');
      if (unacknowledged.length > 0) {
        banner.textContent = 'AUTOMATIC ALARM ACTIVE — ' + reasons;
        banner.className = 'form-message error';
      } else if (environmentalAlarms.length > 0) {
        banner.textContent = 'ALARM ACKNOWLEDGED — ' + reasons + ' (buzzer silenced, warning remains)';
        banner.className = 'form-message warning';
      } else {
        banner.textContent = 'Automatic alarms: normal — ESP32 buzzer off';
        banner.className = 'form-message success';
      }
    }

    const testButton = document.getElementById('testBuzzerButton');
    if (testButton) {
      testButton.disabled = autoAlarmActive;
      testButton.title = autoAlarmActive
        ? 'Disabled while an unacknowledged alarm is sounding'
        : '';
    }
    updateDiagnosticsPanel();
  }

  function updateDiagnosticsPanel() {
    const d = deviceDiagnostics || {};
    const a = diagAlarmState || {};
    const yesNo = function (v) { return v === undefined ? '—' : (v ? 'YES' : 'NO'); };
    setText('diagTempAlarm', yesNo(a.temp));
    setText('diagHumidityAlarm', yesNo(a.humidity));
    setText('diagEnvAlarm', yesNo(a.env));
    setText('diagAckState', a.ack || 'NONE');
    setText('diagFanDemand', d.fan_demand || '—');
    setText('diagFanMode', fanMode || 'AUTO');
    setText('diagFanState', d.fan_status || '—');
    setText('diagBuzzerState', (d.buzzer_status === null || d.buzzer_status === undefined) ? '—' : (Number(d.buzzer_status) ? 'ON' : 'OFF'));
    setText('diagTestState', Number(d.buzzer_test_active) ? 'RUNNING' : 'IDLE');
  }

  function renderAlarms(payload) {
    const activeList = document.getElementById('activeAlarmsList');
    const historyList = document.getElementById('alarmHistoryList');
    const statusBadge = document.getElementById('alarmStatusBadge');
    if (!activeList || !historyList) return;

    activeAlarmCount = payload.active_count || (payload.active ? payload.active.length : 0);
    const active = payload.active || [];
    const history = (payload.history || []).slice(0, 8);

    activeList.innerHTML = active.length ? active.map(function (alarm) {
      return '<div class="alarm-item severity-' + escapeHtml(String(alarm.severity).toLowerCase()) + ' color-' + escapeHtml(alarm.color) + '" data-alarm-id="' + alarm.id + '">' +
        '<div class="alarm-item-head"><strong>' + alarmLabel(alarm) + '</strong><span class="status-badge ' + escapeHtml(alarm.severity === 'critical' ? 'danger' : (alarm.severity === 'warning' ? 'warning' : 'info')) + '">' + escapeHtml(alarm.status_label || alarm.status) + '</span></div>' +
        '<p>' + escapeHtml(alarm.message) + '</p>' +
        '<div class="alarm-meta"><span>Value: ' + metricText(alarm) + '</span><span>Threshold: ' + thresholdText(alarm) + '</span><span>Device: ' + escapeHtml(alarm.device_id || '—') + '</span><span>' + escapeHtml(alarm.triggered_display || alarm.triggered_at) + '</span></div>' +
        (alarm.status === 'ACTIVE' ? '<button type="button" class="secondary-btn ack-alarm-btn" data-alarm-id="' + alarm.id + '">Acknowledge</button>' : '') +
        '</div>';
    }).join('') : '<div class="empty-state">No active alarms.</div>';

    historyList.innerHTML = history.length ? history.map(function (alarm) {
      return '<div class="alarm-history-item"><span class="status-badge ' + escapeHtml(alarm.status === 'CLEARED' ? 'success' : (alarm.status === 'ACKNOWLEDGED' ? 'warning' : 'danger')) + '">' + escapeHtml(alarm.status_label || alarm.status) + '</span> <strong>' + alarmLabel(alarm) + '</strong> <small>' + escapeHtml(alarm.triggered_display || alarm.triggered_at) + '</small></div>';
    }).join('') : '<div class="empty-state">No alarm history yet.</div>';

    if (statusBadge) {
      statusBadge.textContent = activeAlarmCount ? activeAlarmCount + ' active' : 'Normal';
      statusBadge.className = 'status-badge ' + (activeAlarmCount ? 'danger' : 'success');
    }
    setText('activeAlarmPill', 'Active alarms: ' + activeAlarmCount);
    updateAlarmPower(payload.alarm_enabled);
    const environmentalAlarms = active.filter(function (alarm) {
      return alarm.category === 'TEMPERATURE' || alarm.category === 'HUMIDITY';
    });
    updateAutomaticAlarmState(environmentalAlarms);
    updateFanModeUI(payload.fan_mode || 'AUTO');
    updateFanOverrideWarning(payload.fan_mode || 'AUTO', environmentalAlarms.length > 0);
  }

  function updateFanModeUI(mode) {
    fanMode = mode || 'AUTO';
    document.querySelectorAll('.fan-mode-btn').forEach(function (btn) {
      btn.classList.toggle('active', btn.dataset.fanMode === fanMode);
    });
  }

  function updateFanOverrideWarning(mode, environmentalAlarmActive) {
    const warning = document.getElementById('fanOverrideWarning');
    if (warning) {
      const show = mode === 'MANUAL_OFF' && environmentalAlarmActive;
      warning.style.display = show ? '' : 'none';
    }
  }

  document.querySelectorAll('.fan-mode-btn').forEach(function (btn) {
    btn.addEventListener('click', async function () {
      if (!alarmsApiUrl) return;
      try {
        const response = await fetch(alarmsApiUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'set_fan_mode', fan_mode: btn.dataset.fanMode })
        });
        const payload = await response.json();
        if (payload.success) {
          updateFanModeUI(payload.fan_mode);
          loadAlarms();
        }
      } catch (error) {
        console.error('Unable to set fan mode', error);
      }
    });
  });

  async function loadAlarms() {
    if (!alarmsApiUrl) return;
    try {
      const response = await fetch(alarmsApiUrl, { cache: 'no-store' });
      const payload = await response.json();
      if (payload.success) renderAlarms(payload);
    } catch (error) {
      console.error('Unable to load alarms', error);
    }
  }

  async function acknowledgeAlarm(id) {
    if (!alarmsApiUrl) return;
    try {
      await fetch(alarmsApiUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'acknowledge', alarm_id: id })
      });
      loadAlarms();
    } catch (error) {
      console.error('Unable to acknowledge alarm', error);
    }
  }

  function updateAlarmPower(enabled) {
    const button = document.getElementById('alarmPowerButton');
    if (button) {
      button.dataset.enabled = enabled ? '1' : '0';
      button.textContent = enabled ? 'Alarm ON' : 'Alarm OFF';
    }
    setText('alarmPowerState', 'Alarm: ' + (enabled ? 'ON' : 'OFF'));
  }

  const alarmPowerButton = document.getElementById('alarmPowerButton');
  if (alarmPowerButton && alarmsApiUrl) {
    alarmPowerButton.addEventListener('click', async function () {
      const enabled = alarmPowerButton.dataset.enabled === '1' ? 0 : 1;
      try {
        await fetch(alarmsApiUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'set_alarm_enabled', enabled: enabled })
        });
        loadAlarms();
      } catch (error) {
        console.error('Unable to update alarm power', error);
      }
    });
  }

  const ackSilenceButton = document.getElementById('ackSilenceButton');
  if (ackSilenceButton && alarmsApiUrl) {
    ackSilenceButton.addEventListener('click', async function () {
      ackSilenceButton.disabled = true;
      try {
        await fetch(alarmsApiUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'acknowledge_environmental' })
        });
      } catch (error) {
        console.error('Unable to acknowledge alarms', error);
      } finally {
        loadAlarms();
        window.setTimeout(function () { ackSilenceButton.disabled = false; }, 1500);
      }
    });
  }

  const testBuzzerButton = document.getElementById('testBuzzerButton');
  if (testBuzzerButton && alarmsApiUrl) {
    testBuzzerButton.addEventListener('click', async function () {
      if (testBuzzerButton.disabled) return;  // automatic alarm in progress
      testBuzzerButton.disabled = true;
      testBuzzerButton.textContent = 'Testing…';
      try {
        await fetch(alarmsApiUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'test_buzzer' })
        });
      } catch (error) {
        console.error('Unable to request buzzer test', error);
      } finally {
        window.setTimeout(function () {
          // Re-enable only if no automatic environmental alarm is active.
          testBuzzerButton.disabled = autoAlarmActive;
          testBuzzerButton.textContent = 'Test buzzer';
        }, 3000);
      }
    });
  }

  // --- TEST FAN: 5-second relay test commanded via the alarms API -------
  function setFanTestLabel(text) {
    setText('fanTestStatus', 'Fan test: ' + text);
  }

  function updateFanTestStatus() {
    const btn = document.getElementById('testFanButton');
    if (fanTestRunning) {
      const remaining = Math.max(0, Math.ceil((fanTestEndTime - Date.now()) / 1000));
      setFanTestLabel('RUNNING — ' + remaining + 's');
      if (btn) btn.disabled = true;
      return;
    }
    if (btn) btn.disabled = false;
    if (!deviceOnline) {
      setFanTestLabel('DEVICE OFFLINE');
      return;
    }
    const reported = deviceDiagnostics.fan_test_status;
    if (reported === 'RUNNING') {
      setFanTestLabel('RUNNING');
    } else if (reported === 'COMPLETED') {
      setFanTestLabel('COMPLETED — relay output confirmed ON (physical fan rotation cannot be verified without a feedback sensor)');
    } else {
      setFanTestLabel('READY');
    }
  }

  const testFanButton = document.getElementById('testFanButton');
  if (testFanButton && alarmsApiUrl) {
    testFanButton.addEventListener('click', async function () {
      if (fanTestRunning || testFanButton.disabled) return;
      if (!deviceOnline) {
        setFanTestLabel('DEVICE OFFLINE');
        return;
      }
      fanTestRunning = true;
      fanTestEndTime = Date.now() + 5000;
      setFanTestLabel('RUNNING — 5s');
      testFanButton.disabled = true;
      try {
        await fetch(alarmsApiUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'test_fan' })
        });
      } catch (error) {
        console.error('Unable to request fan test', error);
        fanTestRunning = false;
        setFanTestLabel('FAILED — command not delivered');
        testFanButton.disabled = false;
        return;
      }
      // Watch for the device-reported result; the ESP32 uploads every ~10 s,
      // so allow up to 20 s for RUNNING/COMPLETED to appear.
      const deadline = Date.now() + 20000;
      const poll = window.setInterval(function () {
        const reported = deviceDiagnostics.fan_test_status;
        if (reported === 'COMPLETED' || reported === 'RUNNING' || Date.now() > deadline) {
          window.clearInterval(poll);
          fanTestRunning = false;
          if (reported !== 'COMPLETED' && reported !== 'RUNNING') {
            setFanTestLabel('FAILED — no confirmation from device');
          }
          updateFanTestStatus();
        }
      }, 1000);
    });
  }
  if (fanTestTimer === null) {
    fanTestTimer = window.setInterval(updateFanTestStatus, 1000);
  }

  document.addEventListener('click', function (event) {
    const button = event.target.closest('.ack-alarm-btn');
    if (button) {
      event.preventDefault();
      acknowledgeAlarm(button.dataset.alarmId);
    }
  });

  if (alarmsApiUrl) {
    loadAlarms();
    window.setInterval(loadAlarms, livePollMs);
  }

  if (hasLiveElements() && apiUrl) {
    loadLatestReading();
    window.setInterval(loadLatestReading, livePollMs);
  }

  function hasLiveElements() {
    return document.getElementById('liveTemperature') || document.getElementById('dashboardTemperature');
  }
});
