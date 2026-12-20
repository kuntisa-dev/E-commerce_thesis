import {
  BriefcaseBusiness,
  GraduationCap,
  Presentation,
  UserRound,
} from "lucide-react";
import { posterProfile, type Poster } from "@/lib/api";
import { Avatar } from "./ui/shared";

const roleIcons = {
  Student: GraduationCap,
  Lecturer: Presentation,
  Staff: BriefcaseBusiness,
  Member: UserRound,
};

export function PosterCard({ person }: { person: Poster }) {
  const { role, detail } = posterProfile(person);
  const Icon = roleIcons[role];
  return (
    <header className="card-poster" data-role={role}>
      <Avatar name={person.name} />
      <div className="poster-heading">
        <strong>
          <span className="sr-only">Posted by </span>
          {person.name}
        </strong>
        <span className="poster-role">
          <Icon aria-hidden="true" size={14} />
          {role}
        </span>
      </div>
      {detail && <span className="poster-field">{detail}</span>}
    </header>
  );
}
