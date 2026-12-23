(function () {
  var box = document.getElementById('pickmap');
  if (!box) return;

  var areaSel = document.getElementById('area_id');
  var latIn   = document.getElementById('latitude');
  var lngIn   = document.getElementById('longitude');

  var map = L.map(box).setView([23.78, 90.39], 12); //starting window of the map zoomed in to dhaka
  
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 200,
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);

  var marker = null;

  function placePin(lat, lng) {
    if (marker){
      marker.setLatLng([lat, lng]);
    }
    else{
      marker = L.marker([lat, lng]).addTo(map);
    }
    latIn.value = lat.toFixed(6);
    lngIn.value = lng.toFixed(6);
  }

  function clearPin() {
    if (marker) { map.removeLayer(marker); marker = null; }
    latIn.value = '';
    lngIn.value = '';
  }

  function centreOnArea() {
    var opt = areaSel.options[areaSel.selectedIndex];
    if (opt && opt.dataset.lat) {
      map.setView([parseFloat(opt.dataset.lat), parseFloat(opt.dataset.lng)], 15);
    }
  }

  map.on('click', function (e) { 
    placePin(e.latlng.lat, e.latlng.lng); 
  });

})();