# Finding a major

Open **All majors** beside the search box or choose **Seller’s major** in Filters to find posts by students in a particular program. The picker lists majors with visible offers first, then programs with no listings yet. Availability covers the whole marketplace. Other filters can narrow those results further.

- Type part of a name, a Khmer keyword, or a shortcut. Try `science`, `វិទ្យាសាស្ត្រកុំព្យូទ័រ`, `CS` or `DSE`. An exact shortcut wins over a partial match.
- Use the arrow keys and Enter, or tap a result. Escape cancels. To remove the major, select **All majors** or use the × on its filter.
- Bookmark the Browse page to reuse a selection. [Architecture posts, sorted by study year](http://127.0.0.1:3000/home?sort=study_year&major=Architecture) uses the fictional student data. A bookmark can include `major`, `study_year`, `study_area`, `category` and `sort`. The app keeps typed names and free-text searches out of generated links. A saved link still requires sign-in.

## Finding items for a subject

**Study areas** groups items from every member by their intended use. For example, a student studying Architecture can sell a computer under **IT & Software**. Filtering by both fields finds [computing supplies sold by Architecture students](http://127.0.0.1:3000/home?study_area=IT+%26+Software&major=Architecture).

The [study area vocabulary](../backend/config/study_areas.php) supplies the tile order and English and Khmer keywords. Matching checks the title first and then the description. English uses whole words and phrases. Khmer supports text without spaces. Up to three distinct matches appear in vocabulary order within each field. Unmatched books use the seller’s mapped area if available. Everything else without a match goes into General. Editing the suggestions switches the item to manual mode. General can only appear alone. The seller's academic profile stays unchanged.

The listing API accepts an ordered `study_areas` array. An empty array or null restores automatic matching. Omitting the field on an edit preserves manual choices. Older clients can send a single `study_area`, which also remains in responses as the first area. The `study_area` query filter matches any member of the array. A PostgreSQL GIN index supports the filter. A separate optional `target_year` from 1 to 8 describes the intended course year. The existing `study_year` filter still refers to the seller.

## How For You works

[For You](http://127.0.0.1:3000/home?sort=for_you) uses the signed-in viewer's verified major for students or department for other members. The [program map](../backend/config/area_majors.php) groups known programs into marketplace areas after the major directory resolves aliases. An exact area name also works. With no mapped program, members see the newest available posts from other people.

1. Apply normal visibility rules and search filters. Exclude the viewer's own posts and reserved items.
2. Put items matching the viewer’s area first. Each listing appears once even if it has several areas.
3. Within each group, students with a known year see their course year first, then any year, then other years.
4. Sort ties by newest creation date and then descending ID. Return up to 24 items per page.

The browser previews suggestions locally and the API recomputes automatic matches when saving. The ranking uses no browsing history or external model. A saved link contains the sort choice. The person opening it gets their own recommendations.

## Maintaining the search vocabulary

[The search configuration](../backend/config/majors.php) starts with 44 search entries. These include fields of study, specializations and graduate programs. The app uses shorter English labels, alternate spellings, Khmer keywords and abbreviations for discovery. This list does not certify enrollment, admissions availability or Norton's ID API codes. The original verified profile determines what appears on a listing card.

[MajorDirectory](../backend/app/Services/MajorDirectory.php) combines the vocabulary with majors found on discoverable listings. New names can appear before they have aliases. Add an unambiguous name or shortcut to the configuration to support another spelling. Each shortcut should identify only one search entry. Test mixed-major results before deploying changes.

### Norton University references

These public academic pages informed the initial search entries. Confirm the university's data contract separately before mapping identity records.

- Computing and engineering draw on [Computer Studies](https://www.norton-u.com/academics/cs/dcs/dcs-majors), the [College of Sciences](https://norton-u.com/academics/cs/cs-message-from-dean), [Civil Engineering](https://norton-u.com/academics/cs/civil-engineering/civil-message-from-head) and [Electrical and Electronic Engineering](https://www.norton-u.com/academics/cs/eee/ele-majors).
- Social sciences draw on [Business](https://www.norton-u.com/academics/social-sciences/css-business/bba-majors), [Economics](https://www.norton-u.com/academics/social-sciences/css-economics/econs-majors), [Law](https://www.norton-u.com/academics/social-sciences/css-law/law-majors) and [Hospitality and Tourism](https://www.norton-u.com/academics/social-sciences/css-hotel/hotel-majors).
- English fields draw on [Arts, Humanities and Languages](https://www.norton-u.com/academics/cahl/majors). Health entries cover [associate programs](https://www.norton-u.com/academics/fhs/chs-degrees/associate-degree) and [professional and bachelor's programs](https://www.norton-u.com/academics/fhs/chs-degrees/bachelor-degree).
- Graduate entries cover [business administration](https://www.norton-u.com/academics/nugs/graduate-school-programs/mba), [development and international studies](https://www.norton-u.com/academics/nugs/graduate-school-programs/mdis), [information technology](https://www.norton-u.com/academics/nugs/graduate-school-programs/msit), [English and education](https://www.norton-u.com/academics/nugs/graduate-school-programs/mee), [finance and banking](https://www.norton-u.com/academics/nugs/graduate-school-programs/mbf) and [auditing and accounting](https://www.norton-u.com/academics/nugs/graduate-school-programs/maa).
