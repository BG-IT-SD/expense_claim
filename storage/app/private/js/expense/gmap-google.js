let map, directionsService, directionsRenderer;
let distanceCalculated = false;

const selectedPlaces = {
  origin: null,
  destination: null,
};

const placeSearchStates = {};

window.initMap = function () {
  const mapElement = document.getElementById("map");
  const originInput = document.getElementById("origin");
  const destinationInput = document.getElementById("destination");

  if (!mapElement || !originInput || !destinationInput) {
    return;
  }

  map = new google.maps.Map(mapElement, {
    zoom: 13,
    center: { lat: 13.7563, lng: 100.5018 },
  });

  directionsService = new google.maps.DirectionsService();
  directionsRenderer = new google.maps.DirectionsRenderer({ map: map });

  const searchUrl = document.querySelector(".mapsearch")?.dataset.mapPlaceSearchUrl;

  if (searchUrl) {
    setupPlaceSearch("origin", originInput, searchUrl);
    setupPlaceSearch("destination", destinationInput, searchUrl);
  }
};

window.calculateDistance = function (event) {
  if (event) {
    event.preventDefault();
  }

  const originInput = document.getElementById("origin");
  const destinationInput = document.getElementById("destination");
  const origin = selectedPlaces.origin?.location || originInput?.value.trim();
  const destination = selectedPlaces.destination?.location || destinationInput?.value.trim();

  if (!origin || !destination) {
    alert("กรุณากรอกที่ตั้งต้นทางและปลายทางให้ครบ");
    distanceCalculated = false;
    return;
  }

  if (selectedPlaces.origin) {
    setCoordinates("origin", selectedPlaces.origin.location);
  }

  if (selectedPlaces.destination) {
    setCoordinates("destination", selectedPlaces.destination.location);
  }

  directionsService.route({
    origin: origin,
    destination: destination,
    travelMode: google.maps.TravelMode.DRIVING,
  }, (result, status) => {
    if (status !== "OK") {
      alert("ไม่สามารถคำนวณเส้นทางได้ กรุณาตรวจสอบชื่อสถานที่ให้ชัดเจน");
      distanceCalculated = false;
      return;
    }

    directionsRenderer.setDirections(result);

    const distanceValue = result.routes[0].legs[0].distance.value;
    const distanceText = result.routes[0].legs[0].distance.text;
    const roundTripKm = ((distanceValue / 1000) * 2).toFixed(2);

    setText("distance", distanceText);
    setInputValue("totaldistance_text", roundTripKm);
    setInputValue("totaldistance", roundTripKm);

    if (window.jQuery) {
      $('input[name="checktoil"]:checked').trigger("change");
    }

    distanceCalculated = true;
  });
};

function setupPlaceSearch(side, input, searchUrl) {
  const resultsElement = document.querySelector(`[data-map-place-suggestions="${side}"]`);

  if (!resultsElement) {
    return;
  }

  const state = {
    input: input,
    resultsElement: resultsElement,
    searchUrl: searchUrl,
    timer: null,
    requestId: 0,
    googlePlacesLibraryPromise: null,
    googlePlacesLibrary: null,
    googleSessionToken: null,
  };

  placeSearchStates[side] = state;

  input.addEventListener("input", () => {
    clearSelection(side);
    state.requestId += 1;
    window.clearTimeout(state.timer);

    const query = input.value.trim();

    if (query.length < 2) {
      hideResults(state);
      return;
    }

    if (query.length > 120) {
      renderMessage(state, "คำค้นยาวเกินไป");
      return;
    }

    renderMessage(state, "กำลังค้นหาในระบบ...");
    const requestId = state.requestId;
    state.timer = window.setTimeout(() => searchInternalPlaces(side, query, requestId), 300);
  });
}

async function searchInternalPlaces(side, query, requestId) {
  const state = placeSearchStates[side];

  try {
    const url = new URL(state.searchUrl, window.location.origin);
    url.searchParams.set("q", query);

    const response = await fetch(url.toString(), {
      headers: { Accept: "application/json" },
      credentials: "same-origin",
    });

    if (!response.ok) {
      throw new Error("Place search request failed");
    }

    const payload = await response.json();

    if (!isCurrentSearch(state, query, requestId)) {
      return;
    }

    if (payload.search_available === false) {
      searchGooglePlaces(side, query, requestId, "ฐานข้อมูลยังไม่มีข้อมูลที่อนุมัติให้ค้น");
      return;
    }

    const places = Array.isArray(payload.data) ? payload.data : [];
    if (places.length > 0) {
      renderPlaces(side, places);
      return;
    }

    searchGooglePlaces(side, query, requestId, "ไม่พบสถานที่ในฐานข้อมูล");
  } catch (error) {
    if (isCurrentSearch(state, query, requestId)) {
      searchGooglePlaces(side, query, requestId, "ค้นหาฐานข้อมูลไม่สำเร็จ");
    }
  }
}

function isCurrentSearch(state, query, requestId) {
  return requestId === state.requestId && state.input.value.trim() === query;
}

function renderPlaces(side, places) {
  const state = placeSearchStates[side];
  state.resultsElement.replaceChildren();

  if (places.length === 0) {
    hideResults(state);
    return;
  }

  state.resultsElement.hidden = false;

  places.forEach((place) => {
    const button = document.createElement("button");
    button.type = "button";
    button.className = "list-group-item list-group-item-action";
    button.setAttribute("role", "option");
    button.textContent = place.name || "สถานที่ไม่มีชื่อ";
    button.addEventListener("click", () => selectInternalPlace(side, place));
    state.resultsElement.appendChild(button);
  });
}

function renderMessage(state, message) {
  state.resultsElement.replaceChildren();
  state.resultsElement.hidden = false;

  const status = document.createElement("div");
  status.className = "list-group-item text-muted";
  status.textContent = message;
  state.resultsElement.appendChild(status);
}

function selectInternalPlace(side, place) {
  const latitude = Number(place.latitude);
  const longitude = Number(place.longitude);

  if (!place.name || !Number.isFinite(latitude) || !Number.isFinite(longitude)) {
    return;
  }

  const state = placeSearchStates[side];
  state.input.value = place.name;
  selectedPlaces[side] = {
    name: place.name,
    location: { lat: latitude, lng: longitude },
  };

  setCoordinates(side, selectedPlaces[side].location);
  setInputValue(side === "origin" ? "map_a_name" : "map_b_name", place.name);
  hideResults(state);
  distanceCalculated = false;
}

async function searchGooglePlaces(side, query, requestId, databaseMessage) {
  const state = placeSearchStates[side];

  try {
    if (!state.googlePlacesLibraryPromise) {
      state.googlePlacesLibraryPromise = google.maps.importLibrary("places");
    }

    state.googlePlacesLibrary = await state.googlePlacesLibraryPromise;

    if (!isCurrentSearch(state, query, requestId)) {
      return;
    }

    if (!state.googleSessionToken) {
      state.googleSessionToken = new state.googlePlacesLibrary.AutocompleteSessionToken();
    }

    renderMessage(state, `${databaseMessage}; กำลังค้นหาด้วย Google...`);
    const { suggestions = [] } = await state.googlePlacesLibrary.AutocompleteSuggestion.fetchAutocompleteSuggestions({
      input: query,
      includedRegionCodes: ["th"],
      language: "th",
      sessionToken: state.googleSessionToken,
    });

    if (!isCurrentSearch(state, query, requestId)) {
      return;
    }

    const predictions = suggestions
      .map((suggestion) => suggestion.placePrediction)
      .filter(Boolean);

    if (predictions.length === 0) {
      renderMessage(state, `${databaseMessage}; ไม่พบสถานที่จาก Google`);
      return;
    }

    renderGooglePlaces(side, predictions, query, requestId);
  } catch (error) {
    if (isCurrentSearch(state, query, requestId)) {
      renderMessage(state, `${databaseMessage}; ค้นด้วย Google ไม่สำเร็จ`);
    }
  }
}

function renderGooglePlaces(side, predictions, query, requestId) {
  const state = placeSearchStates[side];
  state.resultsElement.replaceChildren();
  state.resultsElement.hidden = false;

  predictions.forEach((prediction) => {
    const button = document.createElement("button");
    button.type = "button";
    button.className = "list-group-item list-group-item-action";
    button.setAttribute("role", "option");
    button.textContent = prediction.text.toString();
    button.addEventListener("mousedown", (event) => event.preventDefault());
    button.addEventListener("click", () => selectGooglePlace(side, prediction, query, requestId));
    state.resultsElement.appendChild(button);
  });
}

async function selectGooglePlace(side, prediction, query, requestId) {
  const state = placeSearchStates[side];

  if (!isCurrentSearch(state, query, requestId)) {
    return;
  }

  renderMessage(state, "กำลังโหลดพิกัดสถานที่...");
  try {
    const place = prediction.toPlace();
    await place.fetchFields({ fields: ["displayName", "formattedAddress", "location"] });

    if (!isCurrentSearch(state, query, requestId)) {
      return;
    }

    if (!place.location) {
      renderMessage(state, "โหลดพิกัดจาก Google ไม่สำเร็จ กรุณาเลือกสถานที่อีกครั้ง");
      return;
    }

    const selectedName = place.displayName || place.formattedAddress || prediction.text.toString();
    selectedPlaces[side] = {
      name: selectedName,
      location: { lat: place.location.lat(), lng: place.location.lng() },
    };
    state.input.value = selectedName;
    setCoordinates(side, selectedPlaces[side].location);
    setInputValue(side === "origin" ? "map_a_name" : "map_b_name", selectedName);
    state.googleSessionToken = new state.googlePlacesLibrary.AutocompleteSessionToken();
    hideResults(state);
    distanceCalculated = false;
  } catch (error) {
    if (isCurrentSearch(state, query, requestId)) {
      renderMessage(state, "โหลดพิกัดจาก Google ไม่สำเร็จ กรุณาเลือกสถานที่อีกครั้ง");
    }
  }
}

function clearSelection(side) {
  selectedPlaces[side] = null;

  const fields = side === "origin"
    ? ["latitude", "longitude", "map_a_name"]
    : ["latitude_b", "longitude_b", "map_b_name"];

  fields.forEach((field) => setInputValue(field, ""));
  distanceCalculated = false;
}

function setCoordinates(side, location) {
  if (!location) {
    return;
  }

  if (side === "origin") {
    setInputValue("latitude", location.lat);
    setInputValue("longitude", location.lng);
    return;
  }

  setInputValue("latitude_b", location.lat);
  setInputValue("longitude_b", location.lng);
}

function hideResults(state) {
  state.resultsElement.replaceChildren();
  state.resultsElement.hidden = true;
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
