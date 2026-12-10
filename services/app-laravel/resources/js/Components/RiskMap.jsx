import { MapContainer, TileLayer, Circle, CircleMarker, Popup, Marker, useMap } from 'react-leaflet'
import { useEffect } from 'react'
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

function FitPilotLocations({ districts }) {
    const map = useMap()
    useEffect(() => {
        if (districts.length) {
            map.fitBounds(districts.map(district => [district.lat, district.lng]), { padding: [30, 30], maxZoom: 9, animate: false })
        }
    }, [districts, map])

    return null
}

export default function RiskMap({ districts, facilities, pilot = false }) {
    const center = [10.5, 14.5]
    const zoom = 8
    const RiskMarker = pilot ? CircleMarker : Circle
    return (
        <div className="h-full w-full rounded-lg overflow-hidden border-2 border-gray-200">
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
                        center={[district.lat, district.lng]}
                        radius={pilot ? 7 : (district.risk ?? 0) * 3000}
                        className={pilot ? `pilot-lga-marker pilot-lga-${district.id}` : undefined}
                        pathOptions={{
                            fillColor: riskColors[district.status],
                            fillOpacity: pilot ? 0.75 : 0.4,
                            color: riskColors[district.status],
                            weight: 2,
                        }}
                    >
                        <Popup>
                            <div className="p-2">
                                <h3 className="font-bold text-lg mb-2">{district.name}</h3>
                                <div className="space-y-1 text-sm">
                                    {pilot && <p>{district.state}</p>}
                                    <p><span className="font-semibold">{pilot ? 'Simulated flood-risk score:' : 'Risk Score:'}</span>{' '}
                                        {district.risk == null ? 'Unavailable' : `${pilot ? district.risk.toFixed(1) : district.risk}/10`}
                                    </p>
                                    <p><span className="font-semibold">Status:</span> {district.status}</p>
                                    <p><span className="font-semibold">Vulnerable Children:</span> {district.population ?? 'Unavailable'}</p>
                                    {!pilot && <p><span className="font-semibold">Key Factors:</span> {district.factors}</p>}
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
    )
}