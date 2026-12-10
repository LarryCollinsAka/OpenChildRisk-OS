import { Link } from '@inertiajs/react';
import { Fragment } from 'react';
import RiskMap from './RiskMap';
import { countryQuery, groupByState } from './demoCountry';
import { riskColors } from './riskColors';

export default function NigeriaDashboard({ mapDistricts, stats, boundarySource, savedAlerts }) {
    const locationsByState = groupByState(mapDistricts);

    return (
        <div className="space-y-6">
            <dl className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                {[
                    ['Pilot LGAs', stats.total_districts],
                    ['Pilot states', stats.total_states],
                    ['Saved demo alerts', stats.total_alerts ?? 'Sign in to view'],
                ].map(([label, value]) => (
                    <div key={label} className="rounded-lg border border-gray-200 bg-white p-4">
                        <dt className="text-sm text-gray-600">{label}</dt>
                        <dd className="mt-1 text-xl font-semibold text-gray-900">{value}</dd>
                    </div>
                ))}
            </dl>

            <section aria-labelledby="nigeria-map-heading" className="space-y-3 rounded-lg border border-gray-200 bg-white p-5">
                <h2 id="nigeria-map-heading" className="text-lg font-semibold">Nigeria map · Simulated flood-risk scores</h2>
                <div className="h-[420px]">
                    <RiskMap districts={mapDistricts} pilot />
                </div>
                <p className="text-sm text-gray-600">
                    Location source{' '}
                    <a href={boundarySource.url} className="text-blue-700 underline">{boundarySource.name}</a>
                    {' · '}{boundarySource.credit}
                </p>
            </section>

            <section aria-labelledby="nigeria-table-heading" className="overflow-x-auto rounded-lg border border-gray-200 bg-white">
                <h2 id="nigeria-table-heading" className="px-5 py-4 text-lg font-semibold">LGA risk table · Simulated flood-risk scores</h2>
                <table className="w-full text-left text-sm" aria-labelledby="nigeria-table-heading">
                    <thead className="bg-gray-50 text-gray-700">
                        <tr>
                            <th scope="col" className="px-5 py-3">LGA</th>
                            <th scope="col" className="px-5 py-3">Score / 10</th>
                            <th scope="col" className="px-5 py-3">Status</th>
                            <th scope="col" className="px-5 py-3">Children at risk</th>
                        </tr>
                    </thead>
                    {[...locationsByState].map(([state, locations]) => (
                        <tbody key={state} aria-label={state}>
                            <tr className="border-t border-gray-200 bg-gray-50">
                                <th scope="rowgroup" colSpan="4" className="px-5 py-2">{state} · {locations.length} LGAs</th>
                            </tr>
                            {locations.map(location => (
                                <tr key={location.id} data-location-id={location.id} className="border-t border-gray-100">
                                    <th scope="row" className="px-5 py-3 font-medium">{location.name}</th>
                                    <td className="px-5 py-3 tabular-nums">{location.risk.toFixed(1)}</td>
                                    <td className="px-5 py-3">
                                        <span className="inline-flex items-center gap-2">
                                            <span aria-hidden="true" className="h-2.5 w-2.5 rounded-full"
                                                style={{ backgroundColor: riskColors[location.status] }} />
                                            {location.status}
                                        </span>
                                    </td>
                                    <td className="px-5 py-3 text-gray-600">Unavailable</td>
                                </tr>
                            ))}
                        </tbody>
                    ))}
                </table>
            </section>

            <section aria-labelledby="nigeria-alerts-heading" className="space-y-3 rounded-lg border border-gray-200 bg-white p-5">
                <h2 id="nigeria-alerts-heading" className="text-lg font-semibold">Nigeria alerts</h2>
                {savedAlerts.length > 0 ? (
                    <dl className="space-y-3">
                        {savedAlerts.map(alert => (
                            <Fragment key={alert.id}>
                                <dt>
                                    <Link href={`/alert-demo/${alert.id}` + countryQuery('nigeria')}
                                        className="font-medium text-blue-700 hover:underline">
                                        {alert.district} — {alert.state}
                                    </Link>
                                </dt>
                                <dd className="text-sm text-gray-700">
                                    Cholera scenario result {alert.score} / 10 · {alert.severity} risk
                                </dd>
                            </Fragment>
                        ))}
                    </dl>
                ) : <p className="text-sm text-gray-600">
                    {stats.total_alerts === null ? 'Sign in to view saved Nigeria demo alerts.' : 'No Nigeria demo alerts have been generated.'}
                </p>}
            </section>
        </div>
    );
}
