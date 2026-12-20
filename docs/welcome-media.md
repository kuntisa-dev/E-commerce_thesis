# Welcome, login and marketplace media

The signed-in marketplace uses the gallery’s local `building.jpg` as a static banner. A navy gradient keeps the heading legible, and the crop adapts to the screen width. The same demo usage restrictions apply to this photograph across both pages.

The login page uses a single 2048 × 1365 campus photograph, `norton-campus.jpg`, behind the sign-in card. Next.js serves responsive copies. CSS adjusts the crop and adds a blue gradient. Login makes no video requests.

[FOSSASIA Cambodia with Hong Phuc Dang](https://www.flickr.com/photos/fossasia/15789493167/) by FOSSASIA Team is licensed under [CC BY 2.0](https://creativecommons.org/licenses/by/2.0/). The [original JPEG](https://blog.fossasia.org/wp-content/uploads/2013/11/15789493167_454e68c07c_k.jpg) comes from the [FOSSASIA announcement](https://blog.fossasia.org/fossasia-2014-norton-university-phnom-penh-cambodia-february-28-march-2/).

The welcome page keeps the interactive campus gallery in `frontend/components/campus-gallery.tsx`. All media is served from `frontend/public/norton` without an external player or requests to the university website.

## Welcome page aerial view

`aerial.mp4` uses the drone pass at 2.55–5.88 seconds in the supplied screen recording. The crop removes the player, black bars and captions. The clip plays forward and in reverse for a 6.6-second loop without a jump at the cut. It is a 1064 × 1160 H.264 video at 30 fps with no audio track. The original recording stays outside the app.

Next.js preloads a responsive copy of `aerial.jpg`, the first frame. Visitors who prefer reduced motion or whose browser reports data saving see this still without downloading the video. The still also remains visible if playback fails. The loop pauses off screen and in hidden tabs. Visitors can pause or resume it using the upper-right button.

## Gallery photos

| Local file | University page | Original |
| --- | --- | --- |
| `building.jpg` | [Library and Facility](https://www.norton-u.com/about/library-facility) | [Campus exterior](https://cdn.norton-u.com/nu/public_file/images/about/building.jpg) |
| `library.jpg` | [Library and Facility](https://www.norton-u.com/about/library-facility) | [Library](https://cdn.norton-u.com/nu/public_file/images/about/library.jpg) |
| `exhibition.webp` | [Norton University](https://www.norton-u.com/) | [Students’ exhibition, 2023](https://cdn.norton-u.com/nu/storage/January-2023/students-exhibition-20231673599423.webp) |

The welcome gallery assets are included for the local thesis demo. The university pages do not specify a reuse license, and the recording does not establish ownership of the drone footage. Confirm permission for the welcome photos and footage before public distribution.
