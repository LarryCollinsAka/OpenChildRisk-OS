import RiskMap from './RiskMap'

export default function NigeriaDashboard({ mapDistricts, stats, boundarySource }) {
    return (
        <div className="space-y-6">
            <section className="rounded-lg border border-gray-200 bg-white p-5">
                <p className="text-sm text-gray-700">Risk assessment and alerts are pending local validation.</p>
                <dl className="mt-4 grid grid-cols-2 gap-4">
                    <div>
                        <dt className="text-sm text-gray-600">Pilot states</dt>
                        <dd className="text-2xl font-semibold">{stats.total_states}</dd>
                    </div>
                    <div>
                        <dt className="text-sm text-gray-600">Pilot LGAs</dt>
                        <dd className="text-2xl font-semibold">{stats.total_districts}</dd>
                    </div>
                </dl>
            </section>
            <section className="rounded-lg border border-gray-200 bg-white p-5">
                <h2 className="mb-3 text-lg font-semibold">Pilot locations</h2>
                <div className="h-[min(58vh,36rem)] min-h-80">
                    <RiskMap districts={mapDistricts} pilot />
                </div>
                <p className="mt-3 text-sm text-gray-700">
                    <a className="text-blue-700 underline" href={boundarySource.url}>{boundarySource.name}</a>
                    {' · '}{boundarySource.credit}
                </p>
            </section>
        </div>
    )
}
