let map;
let routeLayer;
let originMarker;
let destinationMarker;
let originPlace = null;
let destinationPlace = null;
let distanceCalculated = false;
const placeSearchStates = {};

const orsAutocompleteUrl = window.orsAutocompleteUrl || "/ors/autocomplete";
const orsDirectionsUrl = window.orsDirectionsUrl || "/ors/directions";
const orsRouteLinkUrl = window.orsRouteLinkUrl || "/ors/route-link";

window.initMap = function () {
  const mapElement = document.getElementById("map");
  const originInput = document.getElementById("origin");
  const destinationInput = document.getElementById("destination");

  if (!mapElement || !originInput || !destinationInput) {
    return;
  }

  if (typeof L === "undefined") {
    alert("Map library is not loaded. Please refresh the page.");
    return;
  }

  map = L.map(mapElement).setView([13.7563, 100.5018], 12);

  L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
    maxZoom: 19,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
  }).addTo(map);

  const mapPlaceSearchUrl = document.querySelector(".mapsearch")?.dataset.mapPlaceSearchUrl;
  const mapPlaceSaveUrl = document.querySelector(".mapsearch")?.dataset.mapPlaceSaveUrl;
  setupAutocomplete(originInput, "origin", mapPlaceSearchUrl, mapPlaceSaveUrl);
  setupAutocomplete(destinationInput, "destination", mapPlaceSearchUrl, mapPlaceSaveUrl);
};

function setupAutocomplete(input, type, mapPlaceSearchUrl, mapPlaceSaveUrl) {
  input.setAttribute("autocomplete", "off");

  let list = document.querySelector(`[data-map-place-suggestions="${type}"]`);

  if (!list) {
    list = document.createElement("div");
    list.className = "list-group mt-2 map-place-suggestions";
    input.insertAdjacentElement("afterend", list);
  }

  list.hidden = true;
  list.style.maxHeight = "220px";
  list.style.overflowY = "auto";
  list.style.position = "relative";
  list.style.zIndex = "1050";

  const state = {
    input: input,
    list: list,
    type: type,
    mapPlaceSearchUrl: mapPlaceSearchUrl,
    mapPlaceSaveUrl: mapPlaceSaveUrl,
    timer: null,
    requestId: 0,
  };
  placeSearchStates[type] = state;

  input.addEventListener("input", () => {
    const text = input.value.trim();
    window.clearTimeout(state.timer);
    state.requestId += 1;
    resetPlace(type);

    if (text.length < 2 || isManualLocationText(text)) {
      clearSuggestions(list);
      return;
    }

    if (text.length > 120) {
      renderMessage(list, "คำค้นยาวเกินไป");
      return;
    }

    const requestId = state.requestId;

    renderMessage(list, "กำลังค้นหาในระบบ...");
    state.timer = window.setTimeout(() => searchInternalPlaces(type, text, requestId), 300);
  });

  input.addEventListener("blur", () => {
    window.setTimeout(() => clearSuggestions(list), 200);
  });
}

async function searchInternalPlaces(type, text, requestId) {
  const state = placeSearchStates[type];

  try {
    const url = new URL(state.mapPlaceSearchUrl, window.location.origin);
    url.searchParams.set("q", text);

    const response = await fetch(url.toString(), {
      headers: { Accept: "application/json" },
      credentials: "same-origin",
    });

    if (!response.ok) {
      throw new Error("Map place search request failed.");
    }

    const payload = await response.json();

    if (!isCurrentSearch(state, text, requestId)) {
      return;
    }

    if (payload.search_available === false) {
      searchOpenPlaces(type, text, requestId, "ฐานข้อมูลยังไม่มีข้อมูลที่อนุมัติให้ค้น");
      return;
    }

    const places = (Array.isArray(payload.data) ? payload.data : [])
      .map((place) => ({
        label: place.name,
        name: place.name,
        lat: Number(place.latitude),
        lng: Number(place.longitude),
        source: place.source,
        attribution: place.attribution,
        attribution_url: place.attribution_url,
      }))
      .filter((place) => place.label && Number.isFinite(place.lat) && Number.isFinite(place.lng));

    if (places.length === 0) {
      searchOpenPlaces(type, text, requestId, "ไม่พบสถานที่ในฐานข้อมูล");
      return;
    }

    renderSuggestions(state.list, places, (place) => {
      selectPlace(type, place, state.input);
      clearSuggestions(state.list);
    });
  } catch (error) {
    if (isCurrentSearch(state, text, requestId)) {
      searchOpenPlaces(type, text, requestId, "ค้นหาฐานข้อมูลไม่สำเร็จ");
    }
  }
}

function isCurrentSearch(state, text, requestId) {
  return requestId === state.requestId && state.input.value.trim() === text;
}

async function searchOpenPlaces(type, text, requestId, databaseMessage) {
  const state = placeSearchStates[type];

  try {
    renderMessage(state.list, `${databaseMessage}; กำลังค้นด้วย Open map provider...`);
    const places = await autocomplete(text);

    if (!isCurrentSearch(state, text, requestId)) {
      return;
    }

    if (places.length === 0) {
      renderMessage(state.list, `${databaseMessage}; ไม่พบผลจาก Open map provider`);
      return;
    }

    renderSuggestions(state.list, places, (place) => {
      selectPlace(type, place, state.input);
      clearSuggestions(state.list);
      saveGeoapifyPlace(type, place);
    });
  } catch (error) {
    if (isCurrentSearch(state, text, requestId)) {
      renderMessage(state.list, `${databaseMessage}; ค้นด้วย Open map provider ไม่สำเร็จ`);
    }
  }
}

function renderMessage(list, message) {
  list.replaceChildren();

  const status = document.createElement("div");
  status.className = "list-group-item text-muted";
  status.textContent = message;
  list.appendChild(status);
  list.hidden = false;
}

function isManualLocationText(text) {
  const value = text.trim();
  const coordinatePattern = /^-?\d{1,2}(?:\.\d+)?\s*,\s*-?\d{1,3}(?:\.\d+)?$/;

  if (coordinatePattern.test(value)) {
    return true;
  }

  try {
    const url = new URL(value);
    return ["http:", "https:"].includes(url.protocol);
  } catch (error) {
    return false;
  }
}

async function autocomplete(text) {
  const url = new URL(orsAutocompleteUrl, window.location.origin);
  url.searchParams.set("text", text);

  const response = await fetch(url.toString(), {
    headers: {
      Accept: "application/json",
    },
  });

  if (!response.ok) {
    throw new Error("Autocomplete request failed.");
  }

  const data = await response.json();
  return data.results || [];
}

async function saveGeoapifyPlace(type, place) {
  const state = placeSearchStates[type];

  try {
    const response = await fetch(state.mapPlaceSaveUrl, {
      method: "POST",
      headers: {
        "Accept": "application/json",
        "Content-Type": "application/json",
        "X-CSRF-TOKEN": getCsrfToken(),
      },
      credentials: "same-origin",
      body: JSON.stringify({
        name: place.name || place.label,
        latitude: place.lat,
        longitude: place.lng,
        attribution: place.attribution,
        attribution_url: place.attribution_url,
      }),
    });

    if (!response.ok) {
      throw new Error("Place save request failed.");
    }

    const result = await response.json();
    renderMessage(state.list, result.saved
      ? "เพิ่มสถานที่ใหม่ในฐานข้อมูลแล้ว"
      : "สถานที่นี้มีในฐานข้อมูลอยู่แล้ว");
    appendGeoapifyAttribution(state.list, [place]);
  } catch (error) {
    renderMessage(state.list, "เลือกสถานที่แล้ว แต่บันทึกลงฐานข้อมูลไม่สำเร็จ");
    appendGeoapifyAttribution(state.list, [place]);
  }
}

function renderSuggestions(list, places, onSelect) {
  clearSuggestions(list);

  if (!places.length) {
    return;
  }

  places.forEach((place) => {
    const button = document.createElement("button");
    button.type = "button";
    button.className = "list-group-item list-group-item-action";
    button.setAttribute("role", "option");
    button.textContent = place.label;
    button.addEventListener("mousedown", (event) => {
      event.preventDefault();
      onSelect(place);
    });
    list.appendChild(button);
  });

  appendGeoapifyAttribution(list, places);

  list.hidden = false;
}

function appendGeoapifyAttribution(list, places) {
  const place = places.find((item) => item.source === "geoapify" || item.attribution);

  if (!place) {
    return;
  }

  const attribution = document.createElement("div");
  attribution.className = "list-group-item small text-muted";

  const dataSourceLink = document.createElement("a");
  dataSourceLink.href = place.attribution_url || "https://www.openstreetmap.org/copyright";
  dataSourceLink.target = "_blank";
  dataSourceLink.rel = "noopener noreferrer";
  dataSourceLink.textContent = place.attribution || "© OpenStreetMap contributors";
  attribution.appendChild(dataSourceLink);
  attribution.appendChild(document.createTextNode(" · "));

  const providerLink = document.createElement("a");
  providerLink.href = "https://www.geoapify.com/";
  providerLink.target = "_blank";
  providerLink.rel = "noopener noreferrer";
  providerLink.textContent = "Powered by Geoapify";
  attribution.appendChild(providerLink);
  list.appendChild(attribution);
}

function clearSuggestions(list) {
  list.replaceChildren();
  list.hidden = true;
}

function resetPlace(type) {
  if (type === "origin") {
    originPlace = null;
    if (originMarker) {
      originMarker.remove();
      originMarker = null;
    }
    setInputValue("latitude", "");
    setInputValue("longitude", "");
    setInputValue("map_a_name", "");
  } else {
    destinationPlace = null;
    if (destinationMarker) {
      destinationMarker.remove();
      destinationMarker = null;
    }
    setInputValue("latitude_b", "");
    setInputValue("longitude_b", "");
    setInputValue("map_b_name", "");
  }

  distanceCalculated = false;
}

function selectPlace(type, place, input) {
  input.value = place.label;

  if (type === "origin") {
    originPlace = place;
    setInputValue("map_a_name", place.name || place.label);
    setInputValue("latitude", place.lat);
    setInputValue("longitude", place.lng);
    originMarker = setMarker(originMarker, place, "Origin");
  } else {
    destinationPlace = place;
    setInputValue("map_b_name", place.name || place.label);
    setInputValue("latitude_b", place.lat);
    setInputValue("longitude_b", place.lng);
    destinationMarker = setMarker(destinationMarker, place, "Destination");
  }

  fitSelectedMarkers();
  distanceCalculated = false;
}

function setMarker(marker, place, label) {
  if (marker) {
    marker.remove();
  }

  return L.marker([place.lat, place.lng]).addTo(map).bindPopup(label);
}

function fitSelectedMarkers() {
  const points = [];

  if (originPlace) {
    points.push([originPlace.lat, originPlace.lng]);
  }

  if (destinationPlace) {
    points.push([destinationPlace.lat, destinationPlace.lng]);
  }

  if (points.length === 1) {
    map.setView(points[0], 14);
  } else if (points.length === 2) {
    map.fitBounds(points, { padding: [40, 40] });
  }
}

async function ensureSelectedPlace(type, inputId) {
  const currentPlace = type === "origin" ? originPlace : destinationPlace;

  if (currentPlace) {
    return currentPlace;
  }

  const input = document.getElementById(inputId);
  const text = input?.value?.trim();

  if (!text) {
    return null;
  }

  const places = await autocomplete(text);
  const place = places[0] || null;

  if (place) {
    selectPlace(type, place, input);
  }

  return place;
}

window.calculateDistance = async function (event) {
  if (event) {
    event.preventDefault();
  }

  const button = document.querySelector('button[onclick*="calculateDistance"]');
  setButtonLoading(button, true);

  try {
    const routeLinkReady = await resolveRouteLinkIfPresent();

    if (!routeLinkReady) {
      distanceCalculated = false;
      return;
    }

    const origin = await ensureSelectedPlace("origin", "origin");
    const destination = await ensureSelectedPlace("destination", "destination");

    if (!origin || !destination) {
      alert("Please select origin and destination.");
      distanceCalculated = false;
      return;
    }

    const response = await fetch(orsDirectionsUrl, {
      method: "POST",
      headers: {
        "Accept": "application/json",
        "Content-Type": "application/json",
        "X-CSRF-TOKEN": getCsrfToken(),
      },
      body: JSON.stringify({
        origin: {
          lat: origin.lat,
          lng: origin.lng,
        },
        destination: {
          lat: destination.lat,
          lng: destination.lng,
        },
      }),
    });

    if (!response.ok) {
      throw new Error("Directions request failed.");
    }

    const result = await response.json();
    drawRoute(result.geometry);
    updateDistance(result.distance_meters, result.distance_text);
    distanceCalculated = true;
  } catch (error) {
    alert("Cannot calculate route. Please check the place names and try again.");
    distanceCalculated = false;
  } finally {
    setButtonLoading(button, false);
  }
};

async function resolveRouteLinkIfPresent() {
  const routeLinkInput = document.getElementById("google_route_link");
  const routeLink = routeLinkInput?.value?.trim();

  if (!routeLink) {
    return true;
  }

  const response = await fetch(orsRouteLinkUrl, {
    method: "POST",
    headers: {
      "Accept": "application/json",
      "Content-Type": "application/json",
      "X-CSRF-TOKEN": getCsrfToken(),
    },
    body: JSON.stringify({
      url: routeLink,
    }),
  });

  if (!response.ok) {
    let message = "อ่านเส้นทางจากลิงก์นี้ไม่ได้ กรุณาวางลิงก์สถานที่ต้นทาง/ปลายทางแยกช่อง";

    try {
      const error = await response.json();
      message = error.message || message;
    } catch (parseError) {
      // Keep the fallback message.
    }

    alert(message);
    return false;
  }

  const result = await response.json();
  const originInput = document.getElementById("origin");
  const destinationInput = document.getElementById("destination");

  if (!result.origin || !result.destination || !originInput || !destinationInput) {
    alert("อ่านเส้นทางจากลิงก์นี้ไม่ได้ กรุณาวางลิงก์สถานที่ต้นทาง/ปลายทางแยกช่อง");
    return false;
  }

  selectPlace("origin", result.origin, originInput);
  selectPlace("destination", result.destination, destinationInput);

  return true;
}

function drawRoute(geometry) {
  if (routeLayer) {
    routeLayer.remove();
  }

  if (!geometry) {
    return;
  }

  routeLayer = L.geoJSON(geometry, {
    style: {
      color: "#0d6efd",
      weight: 5,
      opacity: 0.85,
    },
  }).addTo(map);

  map.fitBounds(routeLayer.getBounds(), { padding: [40, 40] });
}

function updateDistance(distanceMeters, distanceText) {
  const oneWayKm = Number(distanceMeters || 0) / 1000;
  const roundTripKm = (oneWayKm * 2).toFixed(2);

  setText("distance", distanceText || oneWayKm.toFixed(2) + " km");
  setInputValue("totaldistance_text", roundTripKm);
  setInputValue("totaldistance", roundTripKm);

  if (window.jQuery) {
    $('input[name="checktoil"]:checked').trigger("change");
  }
}

function getCsrfToken() {
  return document.querySelector('input[name="_token"]')?.value || "";
}

function setText(id, value) {
  const element = document.getElementById(id);

  if (element) {
    element.innerText = value;
  }
}

function setInputValue(id, value) {
  const element = document.getElementById(id);

  if (element) {
    element.value = value;
  }
}

function setButtonLoading(button, isLoading) {
  if (!button) {
    return;
  }

  if (!button.dataset.originalText) {
    button.dataset.originalText = button.innerText;
  }

  button.disabled = isLoading;
  button.innerText = isLoading ? "Calculating..." : button.dataset.originalText;
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", window.initMap);
} else {
  window.initMap();
}
