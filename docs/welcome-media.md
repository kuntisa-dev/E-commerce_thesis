# Welcome and login media

The login page uses one still image of Norton University, `aerial.jpg`, as a full-page background behind the sign-in card. Next.js serves a responsive copy. Login has no video player or gallery and makes no video requests.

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

These assets are included for the local thesis demo. The university pages do not specify a reuse license, and the recording does not establish ownership of the drone footage. Confirm permission for the photos and footage before public distribution.
