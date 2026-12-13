export default function DashboardMapAndAlerts({ children }) {
    return <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">{children}</div>;
}

export function DashboardMapPanel({ title, legend, children }) {
    return (
        <section className="min-w-0 rounded-lg border border-gray-200 bg-white shadow-sm">
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-6 py-4">
                <h3 className="text-lg font-semibold text-gray-900">{title}</h3>
                {legend}
            </div>
            <div className="h-[440px]">{children}</div>
        </section>
    )
}

export function DashboardMetrics({ items }) {
    return (
        <div className="grid grid-cols-2 gap-3 sm:gap-6 xl:grid-cols-4 mb-6">
            {items.map((stat) => {
                const Icon = stat.icon
                const colorClasses = {
                    red: 'bg-red-50 text-red-600 border-red-200',
                    orange: 'bg-orange-50 text-orange-600 border-orange-200',
                    blue: 'bg-blue-50 text-blue-600 border-blue-200',
                    purple: 'bg-purple-50 text-purple-600 border-purple-200',
                    green: 'bg-green-50 text-green-600 border-green-200',
                }
                return (
                    <div key={stat.name} className="bg-white rounded-lg shadow-sm border border-gray-200 p-3 sm:p-6">
                        <div className="flex flex-col items-start gap-2 sm:flex-row sm:items-center sm:gap-4">
                            <div className="flex-shrink-0">
                                <div className={`size-9 sm:size-12 rounded-lg flex items-center justify-center border-2 ${colorClasses[stat.color]}`}>
                                    <Icon className="w-6 h-6" />
                                </div>
                            </div>
                            <div className="min-w-0 sm:flex-1 [overflow-wrap:anywhere]">
                                <p className="text-sm font-medium text-gray-500">{stat.name}</p>
                                <div className="flex items-baseline mt-1">
                                    <p className="text-3xl font-bold text-gray-900">{stat.value}</p>
                                </div>
                                <p className="text-xs text-gray-500 mt-1">{stat.subtext}</p>
                                <p className="text-xs text-gray-500 mt-1">{stat.trend}</p>
                            </div>
                        </div>
                    </div>
                )
            })}
        </div>
    )
}
