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

export function RoleBadge({ role }: { role: keyof typeof roleIcons }) {
  const Icon = roleIcons[role];
  return (
    <span className="poster-role">
      <Icon aria-hidden="true" size={14} />
      {role}
    </span>
  );
}

export function PosterCard({
  person,
  self = false,
}: {
  person: Poster;
  self?: boolean;
}) {
  const { role, detail } = posterProfile(person);
  const Container = self ? "div" : "header";
  return (
    <Container className="card-poster" data-role={role}>
      <Avatar name={person.name} />
      <div className="poster-heading">
        <strong>
          {!self && <span className="sr-only">Posted by </span>}
          {person.name}
        </strong>
        <RoleBadge role={role} />
      </div>
      {detail && <span className="poster-field">{detail}</span>}
    </Container>
  );
}
