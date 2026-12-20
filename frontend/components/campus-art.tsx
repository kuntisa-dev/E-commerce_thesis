import { useId } from "react";

const route = "M5 96C65 105 113 47 78 43C40 39 66 132 201 28";

function PaperPlane() {
  const trail = useId();
  return (
    <svg className="campus-flight" viewBox="0 0 235 110" aria-hidden="true">
      <mask id={trail}>
        <path
          className="campus-trail"
          d={route}
          fill="none"
          stroke="white"
          strokeWidth="6"
          pathLength={1}
        />
      </mask>
      <path
        d={route}
        mask={`url(#${trail})`}
        stroke="currentColor"
        fill="none"
        strokeWidth="2"
        strokeDasharray="5 7"
        strokeLinecap="round"
      />
      <g className="campus-plane" style={{ offsetPath: `path('${route}')` }}>
        <path fill="#ffd556" d="M-20-15 27 0-20 15-12 1Z" />
        <path fill="#ffad27" d="M-12 1 27 0-6 5-11 13Z" />
        <path fill="#fff1ae" d="M-20-15 27 0-12 1Z" />
        <path fill="#e57f0b" d="M-11 13-6 5-1 7Z" />
      </g>
    </svg>
  );
}

export function CampusArt() {
  return (
    <div className="campus-scene" aria-hidden="true">
      <PaperPlane />
    </div>
  );
}
