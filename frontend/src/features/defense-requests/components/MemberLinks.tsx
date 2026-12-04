import { memberLinks } from "@/features/defense-requests/member";
import { MemberValue } from "@/features/defense-requests/types";
import { ExternalLink } from "lucide-react";
import { Fragment } from "react";

/** " · Lattes · ORCID 0000-…" com links em nova aba. */
export function MemberLinks({ member }: { member: MemberValue }) {
  return (
    <>
      {memberLinks(member).map((link) => (
        <Fragment key={link.label}>
          {" · "}
          <a
            href={link.href}
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex items-center gap-0.5 text-primary underline-offset-2 hover:underline"
          >
            {link.label === "ORCID" ? `ORCID ${link.text}` : link.label} <ExternalLink className="h-3 w-3" aria-hidden />
          </a>
        </Fragment>
      ))}
    </>
  );
}
