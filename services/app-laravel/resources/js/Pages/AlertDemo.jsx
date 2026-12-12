import { Head, Link, useForm } from '@inertiajs/react'

const fieldStyle = 'mt-1 w-full rounded-md border border-gray-300 px-3 py-2 text-gray-900'
const buttonStyle = 'rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-50'

function SignIn() {
    const form = useForm({ email: '', password: '' })

    function submit(event) {
        event.preventDefault()
        form.post('/alert-demo/login', { onFinish: () => form.reset('password') })
    }

    return (
        <form onSubmit={submit} className="max-w-md space-y-4 rounded-lg border border-gray-200 bg-white p-6">
            <h2 className="text-lg font-semibold">Operator sign-in</h2>
            <label className="block text-sm font-medium">
                Email
                <input type="email" autoComplete="username" required className={fieldStyle}
                    value={form.data.email} onChange={event => form.setData('email', event.target.value)} />
            </label>
            <label className="block text-sm font-medium">
                Password
                <input type="password" autoComplete="current-password" required className={fieldStyle}
                    value={form.data.password} onChange={event => form.setData('password', event.target.value)} />
            </label>
            {(form.errors.email || form.errors.password) && (
                <p role="alert" className="text-sm text-red-700">{form.errors.email || form.errors.password}</p>
            )}
            <button disabled={form.processing} className={buttonStyle}>
                {form.processing ? 'Signing in…' : 'Sign in'}
            </button>
        </form>
    )
}

function DemoScenario({ districts, scenario }) {
    const form = useForm({ district_id: '' })
    const inputs = [
        ['Rainfall', `${scenario.rainfall_mm} mm`],
        ['Temperature', `${scenario.temperature} °C`],
        ['Safe sanitation coverage', `${Math.round(scenario.sanitation_coverage * 100)}%`],
        ['Children under five', scenario.under5_population.toLocaleString()],
    ]

    function submit(event) {
        event.preventDefault()
        form.post('/alert-demo/generate')
    }

    return (
        <section className="space-y-5 rounded-lg border border-gray-200 bg-white p-6" aria-labelledby="scenario-heading">
            <div>
                <h2 id="scenario-heading" className="text-lg font-semibold">Cholera scenario</h2>
                <p className="mt-1 text-sm text-gray-600">Simulated inputs for the selected district.</p>
            </div>
            <dl className="grid grid-cols-2 gap-4 rounded-md bg-gray-50 p-4">
                {inputs.map(([label, value]) => (
                    <div key={label}>
                        <dt className="text-sm text-gray-600">{label}</dt>
                        <dd className="font-semibold">{value}</dd>
                    </div>
                ))}
            </dl>
            {districts.length ? (
                <form onSubmit={submit} className="space-y-4">
                    <label className="block text-sm font-medium">
                        District
                        <select required className={fieldStyle} value={form.data.district_id}
                            onChange={event => form.setData('district_id', event.target.value)}>
                            <option value="">Select a district</option>
                            {districts.map(district => (
                                <option key={district.id} value={district.id}>{district.name}</option>
                            ))}
                        </select>
                    </label>
                    {form.errors.district_id && <p role="alert" className="text-sm text-red-700">{form.errors.district_id}</p>}
                    <button disabled={form.processing || !form.data.district_id} className={buttonStyle}>
                        {form.processing ? 'Generating alert…' : 'Generate demo alert'}
                    </button>
                </form>
            ) : <p className="text-sm text-gray-600">No active districts are available.</p>}
        </section>
    )
}

function SavedAlerts({ alerts, selected }) {
    return (
        <section className="space-y-4 rounded-lg border border-gray-200 bg-white p-6" aria-labelledby="alerts-heading">
            <h2 id="alerts-heading" className="text-lg font-semibold">Saved demo alerts</h2>
            {selected && (
                <article data-alert-id={selected.id} data-location-id={selected.district_id} className="space-y-3 rounded-md border border-blue-100 bg-blue-50 p-4" aria-labelledby="saved-alert-heading">
                    <h3 id="saved-alert-heading" className="font-semibold">{selected.district} · {selected.severity} risk</h3>
                    <dl className="space-y-3 text-sm">
                        <div>
                            <dt className="font-semibold">Cholera scenario result</dt>
                            <dd>{selected.score} / 10</dd>
                        </div>
                        <div>
                            <dt className="font-semibold">Why this score</dt>
                            <dd>{selected.reason}</dd>
                        </div>
                        <div>
                            <dt className="font-semibold">Estimated children under five at risk</dt>
                            <dd>{selected.children?.toLocaleString() ?? 'Unavailable'}</dd>
                        </div>
                        <div>
                            <dt className="font-semibold">Recommended action</dt>
                            <dd>{selected.action}</dd>
                        </div>
                        <div>
                            <dt className="font-semibold">Status</dt>
                            <dd className="capitalize">{selected.status}</dd>
                        </div>
                    </dl>
                </article>
            )}
            {alerts.length ? (
                <ul className="divide-y divide-gray-200">
                    {alerts.map(alert => (
                        <li key={alert.id} className="py-2">
                            <Link href={`/alert-demo/${alert.id}`} aria-current={alert.id === selected?.id ? 'page' : undefined}
                                className="text-sm font-medium text-blue-700 hover:underline">
                                {alert.district}
                            </Link>
                            <p className="text-sm text-gray-700">
                                Cholera scenario result {alert.score} / 10 · {alert.severity} risk
                            </p>
                            <p className="text-sm text-gray-700">Recommended action: {alert.action}</p>
                        </li>
                    ))}
                </ul>
            ) : <p className="text-sm text-gray-600">No demo alerts have been generated.</p>}
        </section>
    )
}

export default function AlertDemo({ operator, districts = [], scenario, savedAlerts = [], alert }) {
    return (
        <main className="min-h-screen bg-gray-50 px-4 py-8 text-gray-900 sm:px-8">
            <Head title="Alert demo" />
            <div className="mx-auto max-w-5xl">
                <div className="mb-5 flex flex-wrap items-center justify-between gap-4 text-sm">
                    <Link href="/" className="font-medium text-blue-700 hover:underline">Back to dashboard</Link>
                    {operator && (
                        <div className="flex items-center gap-4">
                            <span>{operator}</span>
                            <Link href="/alert-demo/logout" method="post" as="button" className="font-medium text-blue-700 hover:underline">
                                Sign out
                            </Link>
                        </div>
                    )}
                </div>
                <h1 className="mb-6 text-3xl font-bold tracking-tight">Alert demo · Cameroon</h1>
                {operator ? (
                    <div className="grid items-start gap-6 md:grid-cols-2">
                        <DemoScenario districts={districts} scenario={scenario} />
                        <SavedAlerts alerts={savedAlerts} selected={alert} />
                    </div>
                ) : <SignIn />}
            </div>
        </main>
    )
}
