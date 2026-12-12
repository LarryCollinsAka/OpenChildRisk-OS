import { riskColors } from './riskColors';

export default function RiskLegend({ bands }) {
    return (
        <ul aria-label="Risk score ranges" className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-700">
            {bands.map(({ status, minimum }, index) => (
                <li key={status} className="flex items-center gap-1.5">
                    <span aria-hidden="true" className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: riskColors[status] }} />
                    {status} {index === 0 ? `${minimum}–10` : `${minimum} to <${bands[index - 1].minimum}`}
                </li>
            ))}
        </ul>
    );
}
