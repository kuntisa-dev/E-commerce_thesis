export const sortLabels = {
  newest: "Newest first",
  for_you: "Best match",
  category: "Category A–Z",
  poster: "Poster A–Z",
  study_year: "Study year",
  major: "Major A–Z",
  price_asc: "Lowest price",
  price_desc: "Highest price",
};

// Only these choices travel with a Browse link, even across the sign-in redirect.
export function readBrowseQuery(params: Pick<URLSearchParams, "get">) {
  const text = (key: string, max: number) => {
    const value = params.get(key)?.trim() ?? "";
    return value.length <= max ? value : "";
  };
  const sort = text("sort", 16);
  const year = text("study_year", 5);
  return {
    sort: Object.hasOwn(sortLabels, sort) ? sort : "newest",
    category: text("category", 100),
    study_area: text("study_area", 60),
    major: text("major", 255),
    study_year: /^[1-9]\d*$/.test(year) && Number(year) <= 32767 ? year : "",
  };
}

export function browseQueryString({
  sort,
  category,
  study_area,
  major,
  study_year,
}: ReturnType<typeof readBrowseQuery>) {
  const params = new URLSearchParams();
  if (sort !== "newest") params.set("sort", sort);
  if (category) params.set("category", category);
  if (study_area) params.set("study_area", study_area);
  if (major) params.set("major", major);
  if (study_year) params.set("study_year", study_year);
  return params.size ? "?" + params : "";
}
