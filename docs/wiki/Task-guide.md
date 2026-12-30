A provider should appear on the `health` site with a clinical profile and in the Find a Doc API, and does not yet.

## Steps

1. Open the person in the `people` collection and confirm the base rules hold: `uams_worker_query` is on, `uams_worker_subtype` is `employee`, `uams_employee_subtype` is `regular`, `trainee_type` is none of `resident`, `intern`, `student` or `fellow` (a fellow with a faculty appointment, a role title with a title and a department, passes), `clinical_role_query` and `direct_patient_care_query` are on, and `clinical_profile_disable_query` is not on.
2. Add at least one entry to `clinical_locations` on the person, and publish that location. A scheduled location counts from its date.
3. Satisfy one of the three paths: `appointments_query` and `appointments_individual_query` are both on; a linked published location is set, by a Super Admin, to every provider (or to treatment team members, for a person marked as on a treatment team); or `credentials` holds a clinical credential (`md`, `do`, `dpm`, `od`, `dds`, `dmd` or `cnm`, in either slug form listed in the file).
4. Save the person. The profile shows at `provider/{slug}` on `health`.
5. Request `/api/v1/find-a-doc/providers` and confirm the provider is listed. The list is cached, so a change appears after at most `find_a_doc_api.index_cache_ttl` seconds.

## Reference

- [Reference](Reference.md): `clinical_provider_profile` (the eligibility rules and the scheduled location refresh) and `find_a_doc_api` (the cache and rate limit).

## Link a location to its building

A location should show on the map at its building's main entrance, and does not.

1. Open the location in `clinical_locations` and confirm it is standalone: "Is this location contained within a larger facility" is No. A location that is only part of a building is contained instead, and names the building in **Facility**.
2. Choose the building in **Coterminous Building**, which lists `building` entries only. Use it only when the location takes up the whole building.
3. Save. The profile map moves to the building's main entrance, or to the building's own map point when no entrance is flagged main; with neither, the location's own pin stays.

## Sort locations by distance

A visitor wants the locations nearest to them first.

1. On the locations archive, narrow the list with the search, **Region** or **Location type** fields if wanted, and select **Apply**.
2. Select **Sort by distance**, and allow the browser's location prompt.
3. The matching locations are listed nearest first, 12 to a page, with **Previous** and **Next**. Selecting **Apply** again, or reloading, returns to the order by name.

With no position (the prompt is declined, or the browser cannot find one), the list keeps its order by name and says so. The button is not shown in a browser that has no location support, or with JavaScript off.
