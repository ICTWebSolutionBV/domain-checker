<script setup>
import { ref, watch, onMounted, onBeforeUnmount } from 'vue'

const props = defineProps({
    lat: { type: Number, required: true },
    lon: { type: Number, required: true },
})

const KEY = import.meta.env.VITE_MAPCHIEF_API_KEY
const ZOOM = 8
// The light style of Map Chief has bright blue water: [layers, property, a softer colour]
const LIGHT = [
    [/^water$/, 'fill-color', '#cddfe4'],
    [/^water_(stream|river)$/, 'line-color', '#cddfe4'],
    [/^water_.*label/, 'text-halo-color', '#cddfe4'],
    [/^earth$/, 'fill-color', '#efece5'],
    [/^landuse_(park|urban_green)$/, 'fill-color', '#dbe6d0'],
]
const el = ref(null)
let map = null
let marker = null
let themeObserver = null
let gone = false

const isDark = () => document.documentElement.classList.contains('dark')

onMounted(async () => {
    if (!KEY) return

    // Only fetched when a map is shown: the library is larger than the rest of the page
    const [{ Map, MapStyle }, { Marker, NavigationControl }] = await Promise.all([
        import('@chieftools/mapchief'),
        import('maplibre-gl'),
        import('@chieftools/mapchief/style.css'),
    ])
    if (gone) return

    let dark = isDark()
    map = new Map({
        container: el.value,
        apiKey: KEY,
        style: dark ? MapStyle.DARK : MapStyle.LIGHT,
        language: 'en',
        center: [props.lon, props.lat],
        zoom: ZOOM,
        maxZoom: 18,
        buildings: false,
        attributionControl: { compact: false },
        // A flat map that stays north up
        maxPitch: 0,
        dragRotate: false,
        // Zooming takes Ctrl or Cmd with the wheel, so scrolling the page past the map does not get stuck in it
        cooperativeGestures: true,
    })
    // A new style drops the colours again
    map.on('style.load', () => {
        if (dark) return
        for (const { id } of map.getStyle().layers) {
            for (const [layers, property, colour] of LIGHT) {
                if (layers.test(id)) map.setPaintProperty(id, property, colour)
            }
        }
    })
    map.touchZoomRotate.disableRotation()
    map.keyboard.disableRotation()
    map.addControl(new NavigationControl({ showCompass: false }), 'top-left')

    const dot = document.createElement('div')
    dot.className = 'size-4.5 rounded-full border-2 border-white bg-indigo-600'
    marker = new Marker({ element: dot }).setLngLat([props.lon, props.lat]).addTo(map)

    // The theme toggle flips the dark class on <html>
    themeObserver = new MutationObserver(() => {
        if (dark === isDark()) return
        dark = isDark()
        map.setStyle(dark ? MapStyle.DARK : MapStyle.LIGHT)
    })
    themeObserver.observe(document.documentElement, { attributeFilter: ['class'] })
})

watch(
    () => [props.lon, props.lat],
    (center) => {
        map?.jumpTo({ center, zoom: ZOOM })
        marker?.setLngLat(center)
    },
)

onBeforeUnmount(() => {
    gone = true
    themeObserver?.disconnect()
    map?.remove()
})
</script>

<template>
    <!-- isolate keeps the map's own layers from covering the app's menus -->
    <div v-if="KEY" ref="el" class="isolate w-full" role="region" aria-label="Map of the approximate location" />
</template>
