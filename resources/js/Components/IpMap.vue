<script setup>
import { ref, watch, onMounted, onBeforeUnmount } from 'vue'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'

const props = defineProps({
    lat: { type: Number, required: true },
    lon: { type: Number, required: true },
})

const ZOOM = 9
const el = ref(null)
let map = null
let marker = null
let tiles = null
let themeObserver = null

// Dark Matter in dark mode, Voyager otherwise
function tileUrl() {
    const style = document.documentElement.classList.contains('dark') ? 'dark_all' : 'voyager'
    return `https://basemaps.cartocdn.com/rastertiles/${style}/{z}/{x}/{y}{r}.png?key=${import.meta.env.VITE_CARTO_BASEMAP_KEY ?? ''}`
}

onMounted(() => {
    // Scroll-wheel zoom off, so scrolling the page past the map does not get stuck in it
    map = L.map(el.value, { scrollWheelZoom: false }).setView([props.lat, props.lon], ZOOM)
    tiles = L.tileLayer(tileUrl(), {
        maxZoom: 19,
        // CARTO's terms require this attribution on every map
        attribution:
            '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors, &copy; <a href="https://carto.com/attributions">CARTO</a>',
    }).addTo(map)
    marker = L.circleMarker([props.lat, props.lon], {
        radius: 8,
        color: '#ffffff',
        weight: 2,
        fillColor: '#4f46e5',
        fillOpacity: 1,
    }).addTo(map)

    // The theme toggle flips the dark class on <html>; setUrl only redraws when the URL changes
    themeObserver = new MutationObserver(() => tiles.setUrl(tileUrl()))
    themeObserver.observe(document.documentElement, { attributeFilter: ['class'] })
})

watch(
    () => [props.lat, props.lon],
    (latLon) => {
        map?.setView(latLon, ZOOM)
        marker?.setLatLng(latLon)
    },
)

onBeforeUnmount(() => {
    themeObserver?.disconnect()
    map?.remove()
})
</script>

<template>
    <!-- isolate keeps Leaflet's z-indexes (up to 1000) from covering the app's menus -->
    <div ref="el" class="isolate w-full" role="region" aria-label="Map of the approximate location" />
</template>

<style>
/* Leaflet's controls are white; darken them with the tiles. One class more than leaflet.css, so these win. */
.dark .leaflet-container {
    background: #262626;
}
.dark .leaflet-bar a {
    background-color: #1f2937;
    border-bottom-color: #374151;
    color: #e5e7eb;
}
.dark .leaflet-bar a:hover,
.dark .leaflet-bar a:focus {
    background-color: #374151;
}
.dark .leaflet-bar a.leaflet-disabled {
    background-color: #111827;
    color: #4b5563;
}
.dark .leaflet-container .leaflet-control-attribution {
    background: rgb(17 24 39 / 0.8);
    color: #9ca3af;
}
.dark .leaflet-container .leaflet-control-attribution a {
    color: #818cf8;
}
</style>
