export default function RiderZonePicker({ zones, form }) {
    const selected = form.data.zone_ids;
    const error = form.errors.zone_ids ??
        Object.entries(form.errors).find(([key]) => key.startsWith("zone_ids."))?.[1];

    return (
        <fieldset className="space-y-2">
            <legend className="text-sm font-semibold text-[#102059]">Rider zones</legend>
            <p className="text-sm text-gray-600">With no zones selected, the rider can accept pickups from any zone.</p>
            {zones.length === 0 ? (
                <p className="text-sm text-gray-600">No zones available.</p>
            ) : (
                <div className="grid max-h-48 gap-2 overflow-y-auto rounded-lg border p-3 sm:grid-cols-2">
                    {zones.map((zone) => (
                        <label key={zone.id} className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={selected.includes(zone.id)}
                                onChange={(event) => form.setData("zone_ids", event.target.checked
                                    ? [...selected, zone.id]
                                    : selected.filter((id) => id !== zone.id))}
                            />
                            <span>{zone.name}{zone.status ? "" : " (inactive)"}</span>
                        </label>
                    ))}
                </div>
            )}
            {error && <p role="alert" className="text-sm text-red-600">{error}</p>}
        </fieldset>
    );
}
