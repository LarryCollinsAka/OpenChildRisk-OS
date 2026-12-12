import { MapContainer, TileLayer, Circle, CircleMarker, Popup, Marker, useMap } from 'react-leaflet'
import { useEffect, useRef } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { riskColors } from './riskColors'
import { groupByState } from './demoCountry'

// Fix Leaflet default icon issue with Vite
delete L.Icon.Default.prototype._getIconUrl
L.Icon.Default.mergeOptions({
    iconRetinaUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/images/marker-icon-2x.png',
    iconUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/images/marker-icon.png',
    shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/images/marker-shadow.png',
})

function FitPilotLocations({ districts }) {
    const map = useMap()
    useEffect(() => {
        if (!districts.length) return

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
    }, [districts, map])

    return null
}

export default function RiskMap({ districts, facilities, pilot = false }) {
    const center = [10.5, 14.5]
    const zoom = 8
    const RiskMarker = pilot ? CircleMarker : Circle
    const pilotMarkers = useRef(new Map())
    return (
        <div className="flex h-full w-full flex-col gap-2">
            {pilot && (
                <label className="flex flex-wrap items-center gap-2 text-sm font-medium text-gray-700">
                    Find an LGA on the map
                    <select value="" className="max-w-full rounded-md border border-gray-300 bg-white px-2 py-1"
                        onChange={event => pilotMarkers.current.get(event.target.value)?.openPopup()}>
                        <option value="">Select an LGA</option>
                        {[...groupByState(districts)].map(([state, locations]) => (
                            <optgroup key={state} label={state}>
                                {locations.map(location => (
                                    <option key={location.id} value={location.id}>{location.name}</option>
                                ))}
                            </optgroup>
                        ))}
                    </select>
                </label>
            )}
            <div className="isolate min-h-0 flex-1 overflow-hidden rounded-lg border-2 border-gray-200">
                <MapContainer
                    center={center}
                    zoom={zoom}
                    style={{ height: '100%', width: '100%' }}
                    scrollWheelZoom={true}
                    zoomAnimation={!pilot}
                >
                    <TileLayer
                        attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                        url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                    />

                    {pilot && <FitPilotLocations districts={districts} />}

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
                            radius={pilot ? 7 : (district.risk ?? 0) * 3000}
                            className={pilot ? `pilot-lga-marker pilot-lga-${district.id}` : undefined}
                            pathOptions={{
                                fillColor: pilot ? '#60a5fa' : riskColors[district.status],
                                fillOpacity: pilot ? 0.75 : 0.4,
                                color: pilot ? '#1d4ed8' : riskColors[district.status],
                                weight: 2,
                            }}
                        >
                            <Popup maxWidth={pilot ? 220 : 300}>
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
                                                <p><span className="font-semibold">Vulnerable Children:</span> {district.population ?? 'Unavailable'}</p>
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
                            <Popup>
                                <div className="p-2">
                                    <h3 className="font-bold">{facility.name}</h3>
                                    <p className="text-sm">{facility.type}</p>
                                    <p className="text-xs text-gray-600 mt-1">{facility.status}</p>
                                </div>
                            </Popup>
                        </Marker>
                    ))}
                </MapContainer>
            </div>
        </div>
    )
}