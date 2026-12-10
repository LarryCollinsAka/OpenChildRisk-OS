import { Link } from '@inertiajs/react';
import DashboardMapAndAlerts from './DashboardMapAndAlerts';
import RiskLegend from './RiskLegend';
import RiskMap from './RiskMap';
import { countryQuery, groupByState } from './demoCountry';
import { riskColors } from './riskColors';

const alertDemoUrl = '/alert-demo' + countryQuery('nigeria');
const panelStyle = 'min-w-0 rounded-lg border border-gray-200 bg-white shadow-sm';
const headingStyle = 'border-b border-gray-200 px-4 py-4 text-lg font-semibold sm:px-6';
const cellStyle = 'px-1.5 py-3 align-top sm:px-5';

const recordedTime = new Intl.DateTimeFormat('en-NG', {
    dateStyle: 'medium', timeStyle: 'short', timeZone: 'UTC',
});

function RecordedTime({ date }) {
    return <time dateTime={date}>{recordedTime.format(new Date(date))} UTC</time>;
}

function SavedAlerts({ alerts, signedIn }) {
    return (
        <section aria-labelledby="nigeria-alerts-heading" className={panelStyle}>
            <h2 id="nigeria-alerts-heading" className={headingStyle}>Saved cholera demo alerts</h2>
            <div className="space-y-3 p-4 sm:p-6">
                {alerts.length ? alerts.map(alert => (
                    <article key={alert.id} className="rounded-lg border border-gray-200 bg-gray-50 p-4">
                        <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                            <Link href={`/alert-demo/${alert.id}` + countryQuery('nigeria')}
                                className="font-semibold text-blue-700 hover:underline">
                                {alert.district} — {alert.state}
                            </Link>
                            <span className="text-xs font-semibold uppercase text-gray-700">{alert.severity} severity</span>
                        </div>
                        <p className="mt-1 text-sm text-gray-700">Cholera scenario result {alert.score} / 10</p>
                    </article>
                )) : (
                    <>
                        <p className="text-sm text-gray-600">
                            {signedIn ? 'No Nigeria demo alerts have been generated.' : 'Sign in to view saved Nigeria demo alerts.'}
                        </p>
                        <Link href={alertDemoUrl} className="inline-block text-sm font-medium text-blue-700 underline">
                            Go to alert demo
                        </Link>
                    </>
                )}
            </div>
        </section>
    );
}

function RecentActivity({ events }) {
    return (
        <section aria-labelledby="nigeria-activity-heading" className={panelStyle}>
            <h2 id="nigeria-activity-heading" className={headingStyle}>What Changed Today</h2>
            <div className="px-4 py-4 sm:px-6">
                {events.length ? (
                    <ul className="divide-y divide-gray-100">
                        {events.map(event => (
                            <li key={event.id} className="flex flex-wrap justify-between gap-x-3 gap-y-1 py-2 text-sm">
                                <span><strong>{event.location} — {event.state}</strong> · Cholera demo alert saved</span>
                                <span className="text-gray-600"><RecordedTime date={event.recordedAt} /></span>
                            </li>
                        ))}
                    </ul>
                ) : <p className="text-sm text-gray-600">No demo activity recorded today.</p>}
            </div>
        </section>
    );
}

function RiskTable({ locationsByState }) {
    return (
        <section aria-labelledby="nigeria-table-heading" className={panelStyle}>
            <h2 id="nigeria-table-heading" className={headingStyle}>LGA Risk Snapshot · Simulated flood-risk scores</h2>
            <div className="overflow-x-auto">
                <table className="w-full table-fixed text-left text-xs sm:text-sm" aria-labelledby="nigeria-table-heading">
                    <thead className="bg-gray-50 text-gray-700">
                        <tr>
                            <th scope="col" className={`${cellStyle} w-[21%]`}>LGA</th>
                            <th scope="col" className={`${cellStyle} w-[15%]`}>Score / 10</th>
                            <th scope="col" className={`${cellStyle} w-[17%]`}>Status</th>
                            <th scope="col" className={`${cellStyle} w-[22%]`}>Children at risk</th>
                            <th scope="col" className={cellStyle}>Key Factors</th>
                        </tr>
                    </thead>
                    {[...locationsByState].map(([state, locations]) => (
                        <tbody key={state} aria-label={state}>
                            <tr className="border-t border-gray-200 bg-gray-50">
                                <th scope="rowgroup" colSpan="5" className="px-4 py-2 sm:px-5">{state} · {locations.length} LGAs</th>
                            </tr>
                            {locations.map(location => (
                                <tr key={location.id} data-location-id={location.id} className="border-t border-gray-100">
                                    <th scope="row" className={`${cellStyle} font-medium`}>{location.name}</th>
                                    <td className={`${cellStyle} tabular-nums`}>{location.risk.toFixed(1)}</td>
                                    <td className={cellStyle}>
                                        <span className="inline-flex flex-wrap items-center gap-1.5">
                                            <span aria-hidden="true" className="h-2.5 w-2.5 shrink-0 rounded-full"
                                                style={{ backgroundColor: riskColors[location.status] }} />
                                            {location.status}
                                        </span>
                                    </td>
                                    <td className={`${cellStyle} break-words text-gray-600`}>Unavailable</td>
                                    <td className={`${cellStyle} text-gray-600`}>{location.factors}</td>
                                </tr>
                            ))}
                        </tbody>
                    ))}
                </table>
            </div>
        </section>
    );
}

function DataFreshness({ boundarySource, latestAlertAt }) {
    return (
        <section aria-labelledby="nigeria-freshness-heading" className={panelStyle}>
            <h2 id="nigeria-freshness-heading" className={headingStyle}>Data Freshness</h2>
            <dl className="grid gap-4 p-4 text-sm sm:grid-cols-3 sm:p-6">
                <div>
                    <dt className="font-semibold">Geographic boundaries</dt>
                    <dd><a href={boundarySource.url} className="text-blue-700 underline">{boundarySource.name}</a></dd>
                    <dd className="text-gray-600">Source credit year {boundarySource.credit_year}</dd>
                </div>
                <div>
                    <dt className="font-semibold">Simulated flood scores</dt>
                    <dd className="text-gray-600">Static demo data</dd>
                </div>
                <div>
                    <dt className="font-semibold">Saved cholera alerts</dt>
                    <dd className="text-gray-600">
                        {latestAlertAt ? <>Last alert saved <RecordedTime date={latestAlertAt} /></> : 'No saved alert timestamp available.'}
                    </dd>
                </div>
            </dl>
        </section>
    );
}

export default function NigeriaDashboard({ mapDistricts, stats, boundarySource, savedAlerts, riskBands, recentActivity, latestAlertAt }) {
    return (
        <div className="space-y-6">
            <dl className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                {[
                    ['Pilot LGAs', stats.total_districts],
                    ['Pilot states', stats.total_states],
                    ['Saved demo alerts', stats.total_alerts ?? 'Sign in to view'],
                ].map(([label, value]) => (
                    <div key={label} className={`${panelStyle} p-4`}>
                        <dt className="text-sm text-gray-600">{label}</dt>
                        <dd className="mt-1 text-xl font-semibold text-gray-900">{value}</dd>
                    </div>
                ))}
            </dl>

            <DashboardMapAndAlerts>
                <section aria-labelledby="nigeria-map-heading" className={panelStyle}>
                    <div className="space-y-2 border-b border-gray-200 px-4 py-4 sm:px-6">
                        <h2 id="nigeria-map-heading" className="text-lg font-semibold">Nigeria map · Simulated flood-risk scores</h2>
                        <RiskLegend bands={riskBands} />
                    </div>
                    <div className="h-[420px] px-4 pt-3 sm:px-6">
                        <RiskMap districts={mapDistricts} pilot />
                    </div>
                    <p className="px-4 py-3 text-sm text-gray-600 sm:px-6">
                        Location source{' '}
                        <a href={boundarySource.url} className="text-blue-700 underline">{boundarySource.name}</a>
                        {' · '}{boundarySource.credit}
                    </p>
                </section>
                <SavedAlerts alerts={savedAlerts} signedIn={stats.total_alerts !== null} />
            </DashboardMapAndAlerts>

            <RecentActivity events={recentActivity} />
            <RiskTable locationsByState={groupByState(mapDistricts)} />
            <DataFreshness boundarySource={boundarySource} latestAlertAt={latestAlertAt} />
        </div>
    );
}
