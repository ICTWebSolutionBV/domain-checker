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

onMounted(() => {
    // Scroll-wheel zoom off, so scrolling the page past the map does not get stuck in it
    map = L.map(el.value, { scrollWheelZoom: false }).setView([props.lat, props.lon], ZOOM)
    L.tileLayer(
        `https://basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png?key=${import.meta.env.VITE_CARTO_BASEMAP_KEY ?? ''}`,
        {
            maxZoom: 19,
            // CARTO's terms require this attribution on every map
            attribution:
                '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors, &copy; <a href="https://carto.com/attributions">CARTO</a>',
        },
    ).addTo(map)
    marker = L.circleMarker([props.lat, props.lon], {
        radius: 8,
        color: '#ffffff',
        weight: 2,
        fillColor: '#4f46e5',
        fillOpacity: 1,
    }).addTo(map)
})

watch(
    () => [props.lat, props.lon],
    (latLon) => {
        map?.setView(latLon, ZOOM)
        marker?.setLatLng(latLon)
    },
)

onBeforeUnmount(() => map?.remove())
</script>

<template>
    <!-- isolate keeps Leaflet's z-indexes (up to 1000) from covering the app's menus -->
    <div ref="el" class="isolate w-full" role="region" aria-label="Map of the approximate location" />
</template>
