export function countryQuery(country) {
    return country === 'nigeria' ? '?country=nigeria' : '';
}

export function groupByState(locations) {
    const groups = new Map();
    for (const location of locations) {
        if (!groups.has(location.state)) groups.set(location.state, []);
        groups.get(location.state).push(location);
    }
    return groups;
}
