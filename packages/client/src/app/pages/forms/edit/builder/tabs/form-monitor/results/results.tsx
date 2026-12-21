import { RemoveButton } from "@components/elements/remove-button/remove";
import {
  Tooltip,
  type TooltipProps,
} from "@components/elements/tooltip/tooltip";
import { Chevron } from "@ff-client/assets/icons/icon";
import { useHover } from "@ff-client/hooks/use-hover";
import type {
  FormTest,
  FormTestsResponse,
  TestGroup,
} from "@ff-client/types/form-monitor";
import translate from "@ff-client/utils/translations";
import CheckmarkIcon from "@ff-icons/actions/checkmark";
import DeleteIcon from "@ff-icons/actions/delete";
import HourglassIcon from "@ff-icons/actions/hourglass";
import CameraIcon from "@ff-icons/camera";
import type { UseQueryResult } from "@tanstack/react-query";
import type { AxiosError } from "axios";
import React, { type ReactNode, useRef } from "react";
import { useOutletContext, useSearchParams } from "react-router-dom";

import { FormMonitorDetailsLoader } from "../form-monitor.loader";
import { useScreenshotModal } from "../form-monitor.screenshot.modal.hooks";
import { DeleteTestModal } from "../form-monitor.test.delete";
import { ErrorMessage, StatusDot, StatusIndicator } from "../monitor.styles";

import {
  ChartContainer,
  DailyTestsContainer,
  DayColumn,
  DurationBadge,
  FormSubmitStatus,
  FormSubmitWrapper,
  NoResults,
  NoTestsMessage,
  NotificationStat,
  NotificationStats,
  NotificationType,
  NotificationTypesContainer,
  PageButton,
  PageInfo,
  PaginationContainer,
  PaginationNav,
  PendingStatus,
  ResponseBlock,
  ResponseText,
  ResultsWrapper,
  ScreenshotButton,
  StatsContainer,
  StatusIcon,
  TableHeader,
  TableTestList,
  TestDescription,
  TestSegment,
  TestTableStyled,
  TestTooltip,
  TestTooltipContent,
  TestTooltipHeader,
} from "./results.styles";
import { SubmissionDurationChart } from "./results.submit.charts";
import { ResultsTabs } from "./results.tabs";

type FormMonitorContext = {
  formTestsQuery: UseQueryResult<FormTestsResponse, AxiosError>;
};

type DeleteModalState = {
  formId: number;
  testId: number;
} | null;

type TestRowProps = {
  test: FormTest;
  formId: number;
  onDelete: (data: DeleteModalState) => void;
  showNotifications: boolean;
};

const tooltipProps: Omit<TooltipProps, "children"> = {
  position: "top",
  animation: "fade",
  delay: [100, 0] as unknown as number,
};

const getStatusIcon = (status: string): ReactNode => {
  switch (status) {
    case "success":
      return <CheckmarkIcon />;
    case "failed":
      return <DeleteIcon />;
    case "pending":
      return <HourglassIcon />;
    default:
      return <HourglassIcon />;
  }
};

const TestRow: React.FC<TestRowProps> = ({
  test,
  formId,
  onDelete,
  showNotifications,
}) => {
  const openScreenshotModal = useScreenshotModal({
    screenshot: test.screenshot,
    beforeSubmitScreenshot: test.beforeSubmitScreenshot,
    testId: test.id,
  });
  const rowRef = useRef<HTMLTableRowElement>(null);
  const isHovering = useHover(rowRef);
  const dateString = test.dateAttempted;

  return (
    <tr ref={rowRef}>
      <td className="no-break">{test.id}</td>
      <td className="no-break" title={dateString}>
        {dateString}
      </td>
      <td className="no-break">
        <StatusIndicator $status={test.totalStatus} $size="sm">
          <StatusDot $size="lg" />
          {translate(test.totalStatus?.toUpperCase())}
        </StatusIndicator>
      </td>
      <td className="no-break">
        <FormSubmitWrapper>
          <FormSubmitStatus $status={test.status}>
            <StatusIcon>{getStatusIcon(test.status)}</StatusIcon>
          </FormSubmitStatus>
          {test.screenshot && (
            <Tooltip title={translate("View Screenshot")} {...tooltipProps}>
              <ScreenshotButton onClick={openScreenshotModal}>
                <CameraIcon />
              </ScreenshotButton>
            </Tooltip>
          )}
          {test.submissionDuration !== 0 && (
            <Tooltip
              title={translate(
                `Submit time is ${test.submissionDuration} seconds`,
                {
                  duration: test.submissionDuration.toFixed(2),
                },
              )}
              {...tooltipProps}
            >
              <DurationBadge>
                {test.submissionDuration.toFixed(1)}s
              </DurationBadge>
            </Tooltip>
          )}
        </FormSubmitWrapper>
      </td>
      {showNotifications && (
        <td>
          {test?.totalNotifications ? (
            test.dateCompleted ? (
              <Tooltip
                html={
                  <TestTooltip>
                    <TestTooltipContent>
                      <NotificationStats>
                        <NotificationStat>
                          <div className="label">{translate("Enabled")}</div>
                          <div className="value">{test.totalNotifications}</div>
                        </NotificationStat>
                        <NotificationStat>
                          <div className="label">{translate("Received")}</div>
                          <div className="value">
                            {test.notifications?.length || 0}
                          </div>
                        </NotificationStat>
                      </NotificationStats>
                      <NotificationTypesContainer>
                        {test.notifications?.map((notification, index) => (
                          <NotificationType key={index}>
                            {notification.type}
                          </NotificationType>
                        ))}
                      </NotificationTypesContainer>
                    </TestTooltipContent>
                  </TestTooltip>
                }
                position="top"
                theme="light"
                animation="fade"
                arrow
                duration={100}
                distance={10}
                size="small"
                hideOnClick={false}
                followCursor
                interactive
                interactiveBorder={12}
              >
                <StatusIndicator
                  $status={
                    test.notifications?.length >= test.totalNotifications
                      ? "success"
                      : "failed"
                  }
                  $size="sm"
                  style={{ cursor: "pointer" }}
                >
                  {test.notifications?.length || 0}/{test.totalNotifications}
                </StatusIndicator>
              </Tooltip>
            ) : (
              <PendingStatus>
                <StatusIcon>
                  <HourglassIcon />
                </StatusIcon>
              </PendingStatus>
            )
          ) : (
            <StatusIndicator $status="inactive" $size="sm">
              N/A
            </StatusIndicator>
          )}
        </td>
      )}
      <td className="no-break">
        {test?.totalResponse && (
          <ResponseBlock>
            <ResponseText>{test.totalResponse}</ResponseText>
          </ResponseBlock>
        )}
      </td>
      <td>
        <Tooltip title={translate("Delete Test")} {...tooltipProps}>
          <RemoveButton
            active={isHovering}
            aria-label={translate("Delete Test")}
            onClick={() =>
              onDelete({
                formId,
                testId: test.id,
              })
            }
          />
        </Tooltip>
      </td>
    </tr>
  );
};

const DailyTestsChart: React.FC<{ groups: TestGroup[] }> = ({ groups }) => {
  // Take only the last 30 days
  const last30Days = groups.slice(0, 30);

  if (last30Days.length === 0) {
    return (
      <NoTestsMessage>
        {translate("No test results available for the last 30 days.")}
      </NoTestsMessage>
    );
  }

  // Find the maximum number of tests in any day
  const maxTestsPerDay = Math.max(
    ...last30Days.map((group) => group.tests.length),
    1,
  );

  return (
    <DailyTestsContainer>
      {last30Days.map((group, index) => (
        <DailyTestColumn
          key={group.date}
          group={group}
          maxTests={maxTestsPerDay}
          isCurrentDay={index === 0}
        />
      ))}
    </DailyTestsContainer>
  );
};

const DailyTestColumn: React.FC<{
  group: TestGroup;
  maxTests: number;
  isCurrentDay: boolean;
}> = ({ group, maxTests, isCurrentDay }) => {
  const columnRef = useRef<HTMLDivElement>(null);
  const isHovering = useHover(columnRef);

  const renderTooltipContent = (test: FormTest): React.JSX.Element => (
    <TestTooltip>
      <TestTooltipHeader>
        <StatusIndicator $status={test.totalStatus} $size="sm">
          <StatusDot $size="md" />
          {translate(test.totalStatus?.toUpperCase())}
        </StatusIndicator>
      </TestTooltipHeader>
      <TestTooltipContent>
        <div className="test-id">Test: {test.id}</div>
        <div className="test-date">{test.dateAttempted}</div>
        {test.totalResponse && (
          <div className="test-response">{test.totalResponse}</div>
        )}
      </TestTooltipContent>
    </TestTooltip>
  );

  const segmentHeight = 100 / maxTests;
  const activeTests = group.tests || [];
  const remainingSegments = isCurrentDay ? maxTests - activeTests.length : 0;

  if (group.isInactive) {
    return (
      <DayColumn ref={columnRef}>
        <Tooltip
          html={
            <TestTooltip>
              <TestTooltipContent>
                <div>{translate("No tests on this day")}</div>
                <div className="test-date">{group.date}</div>
              </TestTooltipContent>
            </TestTooltip>
          }
          position="top"
          theme="light"
          animation="fade"
          arrow
          duration={100}
          distance={10}
          size="small"
          hideOnClick={false}
          followCursor
          interactive
          interactiveBorder={12}
        >
          <TestSegment
            $status="inactive"
            $height={100}
            $offset={0}
            $isLast={true}
            $isHovering={isHovering}
            $isPending={false}
          />
        </Tooltip>
      </DayColumn>
    );
  }

  // Reverse the tests array so the most recent tests appear at the top
  const testsToDisplay = [...activeTests].reverse();

  return (
    <DayColumn ref={columnRef}>
      {testsToDisplay.map((test, index) => (
        <Tooltip
          key={test.id}
          html={renderTooltipContent(test)}
          position="top"
          theme="light"
          animation="fade"
          arrow
          duration={100}
          distance={10}
          size="small"
          hideOnClick={false}
          followCursor
          interactive
          interactiveBorder={12}
        >
          <TestSegment
            key={test.id}
            $status={test.totalStatus}
            $height={segmentHeight}
            $offset={index * segmentHeight}
            $isLast={
              index === testsToDisplay.length - 1 && remainingSegments === 0
            }
            $isHovering={isHovering}
            $isPending={false}
          />
        </Tooltip>
      ))}

      {remainingSegments > 0 &&
        Array.from({ length: remainingSegments }).map((_, index) => (
          <TestSegment
            key={`pending-${index}`}
            $status="inactive"
            $height={segmentHeight}
            $offset={(testsToDisplay.length + index) * segmentHeight}
            $isLast={index === remainingSegments - 1}
            $isHovering={isHovering}
            $isPending={true}
          />
        ))}
    </DayColumn>
  );
};

export const FMResults: React.FC = () => {
  const { formTestsQuery } = useOutletContext<FormMonitorContext>();
  const [searchParams, setSearchParams] = useSearchParams();
  const currentPage = Number(searchParams.get("page")) || 1;
  const [testToDelete, setTestToDelete] =
    React.useState<DeleteModalState>(null);
  const [activeTab, setActiveTab] = React.useState<string>("testResults");

  const { data: formTests, isLoading, isFetching, refetch } = formTestsQuery;

  const ITEMS_PER_PAGE = 100;

  if (isLoading || isFetching) {
    return <FormMonitorDetailsLoader />;
  }

  if (formTests?.error) {
    return <ErrorMessage>{formTests.error?.message}</ErrorMessage>;
  }

  if (!formTests?.tests) {
    return (
      <ResultsWrapper>
        <NoResults>
          <p>{translate("Form Monitor is not enabled for this form.")}</p>
        </NoResults>
      </ResultsWrapper>
    );
  }

  if (formTests?.stats?.total === 0 && formTests?.fmFormStats?.enabled) {
    return (
      <ResultsWrapper>
        <NoResults>
          <p>
            {translate(
              "This form is awaiting its first scan. This could take a few minutes.",
            )}
          </p>
        </NoResults>
      </ResultsWrapper>
    );
  }

  const handlePageChange = (page: number): void => {
    setSearchParams({ page: String(page) });
    window.scrollTo({ top: 0, behavior: "smooth" });
  };

  // Calculate total tests across all groups
  const allTests = formTests.tests.flatMap((group) => group.tests);
  const totalTests = allTests.length;
  const totalPages = Math.ceil(totalTests / ITEMS_PER_PAGE);

  // Get paginated tests
  const startIndex = (currentPage - 1) * ITEMS_PER_PAGE;
  const endIndex = startIndex + ITEMS_PER_PAGE;
  const paginatedTests = allTests.slice(startIndex, endIndex);

  // Total tests and failures
  const total30 = formTests.stats?.total || 0;
  const failed = formTests.stats?.failed || 0;

  // Create tab content
  const last30DaysContent = (
    <StatsContainer>
      <ChartContainer>
        <TestDescription>
          {translate(
            "Of the {total30} tests that have occurred in the last 30 days, {failed} tests have failed for this form.",
            {
              total30,
              failed,
            },
          )}
        </TestDescription>
        <DailyTestsChart groups={formTests.tests} />
      </ChartContainer>
    </StatsContainer>
  );

  const submitTimes = <SubmissionDurationChart groups={formTests.tests} />;

  const tabs = [
    {
      id: "testResults",
      label: "Test Results",
      content: last30DaysContent,
    },
    {
      id: "submitTimes",
      label: "Form Submit Times",
      content: submitTimes,
    },
  ];

  const total = formTests.stats?.total || 0;

  return (
    <ResultsWrapper>
      <ResultsTabs
        tabs={tabs}
        activeTab={activeTab}
        onTabChange={setActiveTab}
      />

      <TableTestList>
        <TableHeader>
          <h3>{translate("Detailed Results")}</h3>
          <TestDescription>
            {translate(
              "A total of {total} tests have been conducted for this form.",
              {
                total,
              },
            )}
          </TestDescription>
        </TableHeader>

        <TestTableStyled>
          <thead>
            <tr>
              <th>{translate("Test ID")}</th>
              <th>{translate("Date")}</th>
              <th>{translate("Status")}</th>
              <th>{translate("Form Submit")}</th>
              {formTests.notifications?.enabled && (
                <th>{translate("Notifications")}</th>
              )}
              <th>{translate("Response")}</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            {paginatedTests.map((test) => (
              <TestRow
                key={test.id}
                test={test}
                formId={formTests.formId}
                onDelete={setTestToDelete}
                showNotifications={formTests.notifications?.enabled || false}
              />
            ))}
          </tbody>
        </TestTableStyled>
      </TableTestList>

      {totalTests > ITEMS_PER_PAGE && (
        <PaginationContainer>
          <PaginationNav aria-label="test results pagination">
            <PageButton
              type="button"
              onClick={() => handlePageChange(currentPage - 1)}
              disabled={currentPage === 1}
              aria-label={translate("Previous Page")}
              title={translate("Previous Page")}
            >
              <Chevron
                direction="left"
                width={14}
                height={14}
                strokeWidth={2.25}
              />
            </PageButton>
            <PageButton
              type="button"
              onClick={() => handlePageChange(currentPage + 1)}
              disabled={currentPage === totalPages}
              aria-label={translate("Next Page")}
              title={translate("Next Page")}
            >
              <Chevron
                direction="right"
                width={14}
                height={14}
                strokeWidth={2.25}
              />
            </PageButton>
          </PaginationNav>
          <PageInfo>
            {translate("Showing")} {startIndex + 1}-
            {Math.min(endIndex, totalTests)} {translate("of")} {totalTests}{" "}
            {translate("tests")}
          </PageInfo>
        </PaginationContainer>
      )}

      {testToDelete && (
        <DeleteTestModal
          formId={testToDelete.formId}
          testId={testToDelete.testId}
          onClose={() => setTestToDelete(null)}
          onSuccess={() => {
            refetch();
          }}
        />
      )}
    </ResultsWrapper>
  );
};
