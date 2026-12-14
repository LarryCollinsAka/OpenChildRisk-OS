import { useState } from 'react'
import { MapPin, MapPinned } from 'lucide-react'
import DashboardMapAndAlerts, { DashboardMapPanel, DashboardMetrics } from './DashboardMapAndAlerts'
import { groupByState } from './demoCountry'
import RiskMap from './RiskMap'

export default function NigeriaDashboard({ mapDistricts, stats, boundarySource }) {
    const [selectedId, setSelectedId] = useState('')
    const selected = mapDistricts.find(location => location.id === selectedId)
    const groups = [...groupByState(mapDistricts)]
    const metrics = groups.map(([state, locations]) => ({
        name: state,
        value: locations.length,
        subtext: locations.length === 1 ? 'Pilot LGA' : 'Pilot LGAs',
        trend: 'GRID3 locations',
        icon: MapPin,
        color: 'blue',
    }))

    return (
        <>
            <div className="mb-6 flex items-center gap-3 rounded-lg border-l-4 border-blue-500 bg-blue-50 p-4 text-blue-900">
                <MapPinned className="size-6 shrink-0" aria-hidden="true" />
                <div className="text-sm">
                    <h2 className="font-semibold">Geography only · {stats.total_districts} LGAs across {stats.total_states} states</h2>
                    <p className="mt-1">Risk assessment and alerts are pending local validation.</p>
                </div>
            </div>

            {groups.length ? (
                <>
                    <DashboardMetrics items={metrics} />
                    <DashboardMapAndAlerts>
                        <DashboardMapPanel title="Northern Nigeria — Pilot map" legend={
                            <div className="flex gap-4 text-xs text-gray-700">
                                <span><span className="mr-1 inline-block size-2.5 rounded-full bg-blue-400" />Pilot LGA</span>
                                <span><span className="mr-1 inline-block size-2.5 rounded-full bg-blue-900 ring-2 ring-blue-300" />Selected</span>
                            </div>
                        }>
                            <RiskMap districts={mapDistricts} pilot selectedId={selected?.id} onSelect={setSelectedId} />
                        </DashboardMapPanel>

                        <section className="min-w-0 rounded-lg border border-gray-200 bg-white shadow-sm">
                            <label className="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-6 py-4 text-sm font-medium text-gray-700">
                                Find an LGA on the map
                                <select className="max-w-full rounded-md border border-gray-300 bg-white px-2 py-1"
                                    value={selected?.id ?? ''} onChange={event => setSelectedId(event.target.value)}>
                                    <option value="">All locations</option>
                                    {groups.map(([state, locations]) => (
                                        <optgroup key={state} label={state}>
                                            {locations.map(location => <option key={location.id} value={location.id}>{location.name}</option>)}
                                        </optgroup>
                                    ))}
                                </select>
                            </label>
                            <div className="space-y-4 p-4 sm:p-6">
                                {groups.map(([state, locations]) => (
                                    <div key={state}>
                                        <h3 className="mb-2 text-sm font-semibold text-gray-900">{state} State</h3>
                                        <div className="flex flex-wrap gap-2">
                                            {locations.map(location => (
                                                <button key={location.id} type="button" aria-pressed={selected === location}
                                                    onClick={() => setSelectedId(selected === location ? '' : location.id)}
                                                    className="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-sm font-medium text-blue-900 hover:bg-blue-100 focus-visible:outline-2 focus-visible:outline-blue-700 aria-pressed:border-blue-900 aria-pressed:bg-blue-900 aria-pressed:text-white">
                                                    {location.name}
                                                </button>
                                            ))}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </section>
                    </DashboardMapAndAlerts>

                    <section aria-live="polite" className="mt-6 rounded-lg border border-gray-200 bg-white shadow-sm">
                        <h3 className="border-b border-gray-200 px-6 py-4 text-lg font-semibold text-gray-900">
                            {selected ? `${selected.name} · ${selected.state} State` : 'Location details'}
                        </h3>
                        {selected ? (
                            <dl className="grid gap-4 p-6 text-sm sm:grid-cols-3">
                                <div><dt className="text-gray-500">GRID3 identifier</dt><dd className="font-semibold">{selected.grid3Code}</dd></div>
                                <div><dt className="text-gray-500">Latitude</dt><dd className="font-semibold">{selected.lat.toFixed(6)}° N</dd></div>
                                <div><dt className="text-gray-500">Longitude</dt><dd className="font-semibold">{selected.lng.toFixed(6)}° E</dd></div>
                            </dl>
                        ) : (
                            <p className="p-6 text-sm text-gray-600">Select an LGA on the map or in the list to see its identifier and coordinates.</p>
                        )}
                    </section>
                </>
            ) : (
                <p className="rounded-lg border border-gray-200 bg-white p-6">No pilot locations available.</p>
            )}

            <section className="mt-6 rounded-lg border border-gray-200 bg-white p-6 text-sm text-gray-700 shadow-sm">
                <h3 className="mb-2 text-lg font-semibold text-gray-900">Geographic coverage</h3>
                <p>Each point represents an LGA. Blue marks locations and selections. Boundaries are omitted.</p>
                <p className="mt-2"><a className="text-blue-700 underline" href={boundarySource.url}>{boundarySource.name}</a>
                    {' · '}{boundarySource.credit}</p>
            </section>
        </>
    )
}
