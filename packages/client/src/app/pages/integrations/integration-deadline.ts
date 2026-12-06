import { differenceInCalendarDays, parseISO } from "date-fns";

export const integrationLocale =
  globalThis.document?.documentElement.lang || undefined;

const dateFormat = new Intl.DateTimeFormat(integrationLocale, {
  dateStyle: "medium",
});

const relativeDateFormat = new Intl.RelativeTimeFormat(integrationLocale, {
  numeric: "auto",
});

export const formatIntegrationCountdown = (days: number) =>
  relativeDateFormat.format(days, "day");

export const getIntegrationNoticeAnchor = (
  id: number,
  status: "retiring" | "upgrade",
  date: string,
) => `integration-notice-${id}-${status}-${date}`;

export type Deadline = {
  date: string;
  formattedDate: string;
  daysLeft: number;
  tone?: "error" | "warning";
};

export const getIntegrationDeadline = (
  date: string | undefined,
  today = new Date(),
): Deadline | undefined => {
  if (!date) {
    return undefined;
  }

  const scheduledDate = parseISO(date);
  const daysLeft = differenceInCalendarDays(scheduledDate, today);
  if (Number.isNaN(daysLeft)) {
    return undefined;
  }

  let tone: Deadline["tone"];
  if (daysLeft <= 14) {
    tone = "error";
  } else if (daysLeft <= 42) {
    tone = "warning";
  }

  return {
    date,
    formattedDate: dateFormat.format(scheduledDate),
    daysLeft,
    tone,
  };
};
