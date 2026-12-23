(function () {
  var el = document.getElementById('issueMap');
  if (!el) return;

  var endpoint = el.dataset.endpoint;
  var issueUrl = el.dataset.issueUrl;
  var fArea     = document.getElementById('fArea');
  var fCategory = document.getElementById('fCategory');
  var countBox  = document.getElementById('mapCount');
  var legendBox = document.getElementById('mapLegend');

  // Severity bands, highest first. The legend is built from this same list.
  var BANDS = [
    { min: 4, color: '#b8293d', label: 'Critical (4 to 5)' },
    { min: 3, color: '#e07b39', label: 'High (3 to 4)' },
    { min: 2, color: '#d4b02f', label: 'Medium (2 to 3)' },
    { min: 0, color: '#2e8b57', label: 'Low (1 to 2)' }
  ];
  var NO_VOTES = { color: '#8a948f', label: 'No votes yet' };

  function colorFor(severity, votes) {
    if (votes === 0) return NO_VOTES.color;
    for (var i = 0; i < BANDS.length; i++) {
      if (severity >= BANDS[i].min) return BANDS[i].color;
    }
    return NO_VOTES.color;
  }

  var map = L.map(el).setView([23.78, 90.39], 12);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);
  var layer = L.layerGroup().addTo(map);

  // Legend
  BANDS.concat([NO_VOTES]).forEach(function (b) {
    var item = document.createElement('span');
    var dot = document.createElement('span');
    dot.className = 'map-dot';
    dot.style.background = b.color;
    item.appendChild(dot);
    item.appendChild(document.createTextNode(' ' + b.label));
    legendBox.appendChild(item);
  });

  // Popups are built with textContent so a malicious title can never run as HTML.
  function line(box, text) {
    var d = document.createElement('div');
    d.className = 'small';
    d.textContent = text;
    box.appendChild(d);
  }

  function popupFor(r) {
    var box = document.createElement('div');
    var a = document.createElement('a');
    a.href = issueUrl + r.id;
    a.className = 'fw-bold';
    a.textContent = '#' + r.id + ' ' + r.title;
    box.appendChild(a);
    line(box, r.category + ' · ' + r.area);
    line(box, 'Near ' + r.landmark);
    line(box, 'Status: ' + r.status);
    line(box, r.votes > 0
      ? 'Severity ' + r.severity.toFixed(1) + ' / 5 from ' + r.votes + ' vote(s)'
      : 'No severity votes yet');
    if (r.duplicates > 0) line(box, r.duplicates + ' duplicate report(s)');
    return box;
  }

  function draw(rows, fit) {
    layer.clearLayers();
    // Draw the most severe last so they sit on top when dots overlap.
    rows.sort(function (a, b) { return a.severity - b.severity; });
    var points = [];
    rows.forEach(function (r) {
      var m = L.circleMarker([r.lat, r.lng], {
        radius: 10,
        color: '#ffffff',
        weight: 2,
        fillColor: colorFor(r.severity, r.votes),
        fillOpacity: 0.92
      });
      m.bindPopup(popupFor(r));
      m.addTo(layer);
      points.push([r.lat, r.lng]);
    });
    countBox.textContent = rows.length + ' active issue(s) shown';
    if (fit && points.length) map.fitBounds(points, { padding: [40, 40], maxZoom: 16 });
  }

  function load(fit) {
    var params = new URLSearchParams();
    if (fArea.value !== '0')     params.set('area', fArea.value);
    if (fCategory.value !== '0') params.set('category', fCategory.value);

    fetch(endpoint + '?' + params.toString())
      .then(function (res) {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
      })
      .then(function (rows) { draw(rows, fit); })
      .catch(function () { countBox.textContent = 'Could not load the issues.'; });
  }

  fArea.addEventListener('change', function () { load(true); });
  fCategory.addEventListener('change', function () { load(true); });
  load(true);
})();