import { Link } from '@inertiajs/react'
import { useEffect, useState } from 'react'
import { CircleMarker, MapContainer, TileLayer, Tooltip, useMap } from 'react-leaflet'
import 'leaflet/dist/leaflet.css'
import { groupByState } from '../Components/demoCountry'

function MapView({ locations, selected }) {
    const map = useMap()

    useEffect(() => {
        if (selected) {
            map.setView([selected.lat, selected.lng], 11, { animate: false })
        } else if (locations.length) {
            map.fitBounds(locations.map(({ lat, lng }) => [lat, lng]), {
                animate: false,
                maxZoom: 8,
                padding: [28, 28],
            })
        }
    }, [map, locations, selected])

    return null
}

export default function MapDemo({ cameroon, nigeria, initialCountry }) {
    const [country, setCountry] = useState(initialCountry)
    const [locationId, setLocationId] = useState('')
    const isNigeria = country === 'NGA'
    const locations = isNigeria ? nigeria.locations : cameroon
    const selected = locations.find(location => location.id === locationId)

    return (
        <main className="min-h-screen bg-gray-50 px-4 py-8 sm:px-8">
            <div className="mx-auto max-w-6xl space-y-5">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <Link href="/" className="text-sm font-medium text-blue-700 hover:underline">Dashboard</Link>
                        <h1 className="mt-1 text-2xl font-semibold text-gray-900">Pilot map demo</h1>
                    </div>
                    {!isNigeria && (
                        <Link href="/alert-demo"
                            className="rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">
                            Run the simulated Cameroon alert
                        </Link>
                    )}
                </header>

                <section className="space-y-4 rounded-lg border border-gray-200 bg-white p-4 sm:p-5">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <label className="grid gap-1 text-sm font-medium text-gray-900">
                            Country
                            <select
                                className="rounded-md border border-gray-300 bg-white px-3 py-2"
                                value={country}
                                onChange={event => {
                                    setCountry(event.target.value)
                                    setLocationId('')
                                }}
                            >
                                <option value="CMR">Cameroon</option>
                                <option value="NGA">Nigeria</option>
                            </select>
                        </label>
                        <label className="grid gap-1 text-sm font-medium text-gray-900">
                            {isNigeria ? 'Pilot LGA' : 'Pilot district'}
                            <select
                                className="rounded-md border border-gray-300 bg-white px-3 py-2"
                                value={locationId}
                                onChange={event => setLocationId(event.target.value)}
                                disabled={!locations.length}
                            >
                                <option value="">All locations</option>
                                {isNigeria ? [...groupByState(locations)].map(([state, districts]) => (
                                    <optgroup key={state} label={state}>
                                        {districts.map(location => (
                                            <option key={location.id} value={location.id}>{location.name}</option>
                                        ))}
                                    </optgroup>
                                )) : locations.map(location => (
                                    <option key={location.id} value={location.id}>
                                        {location.name}{location.state ? ` — ${location.state}` : ''}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>

                    {isNigeria ? (
                        <p className="text-sm text-gray-700">
                            <strong>Real geography.</strong> Each pin is a representative point within a Northern Nigeria LGA.
                            Risk assessment and alerts are pending local validation.{' '}
                            <a className="font-medium text-blue-700 underline" href={nigeria.source.url}>{nigeria.source.name}</a>
                            {' · '}{nigeria.source.credit}
                            {!locations.length && ' Seed the demo database to load the Nigerian LGAs.'}
                        </p>
                    ) : (
                        <p className="text-sm text-gray-700">
                            <strong>Pilot geography.</strong> Pins come from the seeded Cameroon districts.
                            The alert walkthrough uses simulated cholera inputs.
                            {!locations.length && ' Seed the demo database to load the Cameroon districts.'}
                        </p>
                    )}

                    <div className="relative isolate h-[min(56vh,34rem)] min-h-72 overflow-hidden rounded-md border border-gray-200">
                        <MapContainer center={[10.5, 14.5]} zoom={6} zoomAnimation={false} className="h-full w-full">
                            <TileLayer
                                attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                                url="https://tile.openstreetmap.org/{z}/{x}/{y}.png"
                            />
                            <MapView locations={locations} selected={selected} />
                            {locations.map(location => (
                                <CircleMarker
                                    key={location.id}
                                    className={`pilot-map-location pilot-map-location-${location.id}`}
                                    center={[location.lat, location.lng]}
                                    radius={selected === location ? 10 : 7}
                                    pathOptions={{ color: '#1d4ed8', fillColor: '#60a5fa', fillOpacity: 0.8 }}
                                    eventHandlers={{ click: () => setLocationId(location.id) }}
                                >
                                    <Tooltip>{location.name}{isNigeria && ` · ${location.state} State`}</Tooltip>
                                </CircleMarker>
                            ))}
                        </MapContainer>
                    </div>

                    <p aria-live="polite" className="min-h-5 text-sm text-gray-700">
                        {selected && (
                            <>
                                <strong>{selected.name}{selected.state && (isNigeria ? ` · ${selected.state} State` : `, ${selected.state}`)}</strong>
                                {isNigeria && ` · GRID3 ${selected.grid3Code}`}
                                {' · '}{selected.lat.toFixed(6)}° N, {selected.lng.toFixed(6)}° E
                            </>
                        )}
                    </p>
                </section>
            </div>
        </main>
    )
}
