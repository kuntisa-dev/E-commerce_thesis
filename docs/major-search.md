# Finding a major

Open **All majors** beside the search box or choose **Seller’s major** in Filters to find posts by students in a particular program. The picker lists majors with visible offers first, then programs with no listings yet. Availability covers the whole marketplace. Other filters can narrow those results further.

- Type part of a name, a Khmer keyword, or a shortcut. Try `science`, `វិទ្យាសាស្ត្រកុំព្យូទ័រ`, `CS` or `DSE`. An exact shortcut wins over a partial match.
- Use the arrow keys and Enter, or tap a result. Escape cancels. To remove the major, select **All majors** or use the × on its filter.
- Bookmark the Browse page to reuse a selection. [Architecture posts, sorted by study year](http://127.0.0.1:3000/home?sort=study_year&major=Architecture) uses the fictional student data. A bookmark can include `major`, `study_year`, `study_area`, `category` and `sort`. The app keeps typed names and free-text searches out of generated links. A saved link still requires sign-in.

## Finding items for a subject

**Study areas** groups items from every member by their intended use. For example, a student studying Architecture can sell a computer under **IT & Software**. Filtering by both fields finds [computing supplies sold by Architecture students](http://127.0.0.1:3000/home?study_area=IT+%26+Software&major=Architecture).

The [study area vocabulary](../backend/config/study_areas.php) supplies the tile order and title keywords. The first matching area wins. English matching uses whole words and phrases, and Khmer matching supports text without spaces. General covers unmatched titles. The API stores an indexed area on each listing so that filtering happens before pagination. Sellers can set one area manually or return to automatic matching. The verified academic profile is unchanged.

## Maintaining the search vocabulary

[The search configuration](../backend/config/majors.php) starts with 44 search entries. These include fields of study, specializations and graduate programs. The app uses shorter English labels, alternate spellings, Khmer keywords and abbreviations for discovery. This list does not certify enrollment, admissions availability or Norton's ID API codes. The original verified profile determines what appears on a listing card.

[MajorDirectory](../backend/app/Services/MajorDirectory.php) combines the vocabulary with majors found on discoverable listings. New names can appear before they have aliases. Add an unambiguous name or shortcut to the configuration to support another spelling. Each shortcut should identify only one search entry. Test mixed-major results before deploying changes.

### Norton University references

These public academic pages informed the initial search entries. Confirm the university's data contract separately before mapping identity records.

- Computing and engineering draw on [Computer Studies](https://www.norton-u.com/academics/cs/dcs/dcs-majors), the [College of Sciences](https://norton-u.com/academics/cs/cs-message-from-dean), [Civil Engineering](https://norton-u.com/academics/cs/civil-engineering/civil-message-from-head) and [Electrical and Electronic Engineering](https://www.norton-u.com/academics/cs/eee/ele-majors).
- Social sciences draw on [Business](https://www.norton-u.com/academics/social-sciences/css-business/bba-majors), [Economics](https://www.norton-u.com/academics/social-sciences/css-economics/econs-majors), [Law](https://www.norton-u.com/academics/social-sciences/css-law/law-majors) and [Hospitality and Tourism](https://www.norton-u.com/academics/social-sciences/css-hotel/hotel-majors).
- English fields draw on [Arts, Humanities and Languages](https://www.norton-u.com/academics/cahl/majors). Health entries cover [associate programs](https://www.norton-u.com/academics/fhs/chs-degrees/associate-degree) and [professional and bachelor's programs](https://www.norton-u.com/academics/fhs/chs-degrees/bachelor-degree).
- Graduate entries cover [business administration](https://www.norton-u.com/academics/nugs/graduate-school-programs/mba), [development and international studies](https://www.norton-u.com/academics/nugs/graduate-school-programs/mdis), [information technology](https://www.norton-u.com/academics/nugs/graduate-school-programs/msit), [English and education](https://www.norton-u.com/academics/nugs/graduate-school-programs/mee), [finance and banking](https://www.norton-u.com/academics/nugs/graduate-school-programs/mbf) and [auditing and accounting](https://www.norton-u.com/academics/nugs/graduate-school-programs/maa).
