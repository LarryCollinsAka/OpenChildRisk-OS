export function countryQuery(country, districtId) {
    if (country !== 'nigeria') return '';
    return '?country=nigeria' + (districtId ? `&district_id=${encodeURIComponent(districtId)}` : '');
}

export function groupByState(locations) {
    const groups = new Map();
    for (const location of locations) {
        if (!groups.has(location.state)) groups.set(location.state, []);
        groups.get(location.state).push(location);
    }
    return groups;
}
