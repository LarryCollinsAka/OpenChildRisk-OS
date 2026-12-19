import { TileLayer } from 'react-leaflet'

export default function OpenStreetMapTiles() {
    // Identify the site to OSM without sharing the dashboard path or query string.
    return (
        <TileLayer
            url="https://tile.openstreetmap.org/{z}/{x}/{y}.png"
            referrerPolicy="strict-origin-when-cross-origin"
            attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>'
        />
    )
}
