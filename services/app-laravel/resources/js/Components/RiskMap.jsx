import { MapContainer, TileLayer, Circle, CircleMarker, Popup, Marker, useMap } from 'react-leaflet'
import { useEffect, useRef } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { riskColors } from './riskColors'

// Fix Leaflet default icon issue with Vite
delete L.Icon.Default.prototype._getIconUrl
L.Icon.Default.mergeOptions({
    iconRetinaUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/images/marker-icon-2x.png',
    iconUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/images/marker-icon.png',
    shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/images/marker-shadow.png',
})

function FitPilotLocations({ districts, showAll }) {
    const map = useMap()
    useEffect(() => {
        if (!districts.length || !showAll) return

        const bounds = districts.map(district => [district.lat, district.lng])
        const container = map.getContainer()
        const fit = () => {
            if (!container.clientWidth || !container.clientHeight) return
            map.invalidateSize({ pan: false })
            map.fitBounds(bounds, { padding: [26, 26], maxZoom: 9, animate: false })
        }

        fit()
        const observer = new ResizeObserver(fit)
        observer.observe(container)

        return () => observer.disconnect()
    }, [districts, map, showAll])

    return null
}

export default function RiskMap({ districts, facilities, pilot = false, selectedId, onSelect }) {
    const center = [10.5, 14.5]
    const zoom = 8
    const RiskMarker = pilot ? CircleMarker : Circle
    const pilotMarkers = useRef(new Map())

    useEffect(() => {
        if (!pilot) return
        const marker = pilotMarkers.current.get(selectedId)
        if (marker) {
            marker.bringToFront()
            marker.openPopup()
        } else {
            pilotMarkers.current.forEach(point => point.closePopup())
        }
    }, [pilot, selectedId])

    return (
        <div className="flex h-full w-full flex-col gap-2">
            <div className="isolate min-h-0 flex-1 overflow-hidden rounded-lg border-2 border-gray-200">
                <MapContainer
                    center={center}
                    zoom={zoom}
                    style={{ height: '100%', width: '100%' }}
                    scrollWheelZoom={true}
                    zoomAnimation={!pilot}
                    fadeAnimation={!pilot}
                >
                    <TileLayer
                        attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                        url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                    />

                    {pilot && <FitPilotLocations districts={districts} showAll={!selectedId} />}

                    {/* District Risk Circles */}
                    {districts.map((district) => (
                        <RiskMarker
                            key={district.id ?? district.name}
                            ref={pilot ? marker => {
                                if (marker) {
                                    pilotMarkers.current.set(district.id, marker)
                                } else {
                                    pilotMarkers.current.delete(district.id)
                                }
                            } : undefined}
                            center={[district.lat, district.lng]}
                            eventHandlers={pilot ? { click: () => onSelect(district.id) } : undefined}
                            radius={pilot ? (selectedId === district.id ? 10 : 7) : (district.risk ?? 0) * 3000}
                            className={pilot ? `pilot-lga-marker pilot-lga-${district.id}` : undefined}
                            pathOptions={{
                                fillColor: pilot ? (selectedId === district.id ? '#1e3a8a' : '#60a5fa') : riskColors[district.status],
                                fillOpacity: pilot ? 0.75 : 0.4,
                                color: pilot ? (selectedId === district.id ? '#93c5fd' : '#1d4ed8') : riskColors[district.status],
                                weight: 2,
                            }}
                        >
                            <Popup maxWidth={220} maxHeight={250} autoPanPaddingTopLeft={[8, 84]}>
                                <div className="p-2">
                                    <h3 className="font-bold text-lg mb-2">{district.name}</h3>
                                    <div className="space-y-1 text-sm">
                                        {pilot ? (
                                            <>
                                                <p>{district.state} State</p>
                                                <p>GRID3 {district.grid3Code}</p>
                                                <p>{district.lat.toFixed(6)}, {district.lng.toFixed(6)}</p>
                                            </>
                                        ) : (
                                            <>
                                                <p><span className="font-semibold">Risk Score:</span>{' '}
                                                    {district.risk == null ? 'Unavailable' : `${district.risk}/10`}
                                                </p>
                                                <p><span className="font-semibold">Status:</span> {district.status}</p>
                                                <p><span className="font-semibold">District population:</span> {district.population ?? 'Unavailable'}</p>
                                                <p><span className="font-semibold">Key Factors:</span> {district.factors}</p>
                                            </>
                                        )}
                                    </div>
                                </div>
                            </Popup>
                        </RiskMarker>
                    ))}

                    {/* Health Facilities */}
                    {facilities && facilities.map((facility) => (
                        <Marker
                            key={facility.name}
                            position={[facility.lat, facility.lng]}
                        >
                            <Popup maxWidth={220} autoPanPaddingTopLeft={[8, 84]}>
                                <div className="p-2">
                                    <h3 className="font-bold">{facility.name}</h3>
                                    <p className="text-sm">{facility.type}</p>
                                    <p className="text-xs text-gray-600 mt-1">Example status · {facility.status}</p>
                                </div>
                            </Popup>
                        </Marker>
                    ))}
                </MapContainer>
            </div>
        </div>
    )
}