import config, { Edition } from "@config/freeform/freeform.config";
import { useQueryFormsWithStats } from "@ff-client/queries/forms";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { useEffect } from "react";
import { ActivityAlerts } from "../../activity-alerts/activity-alerts";
import type { FormSearchProps } from "../../form-search";
import { createFormSearch } from "../../form-search.utils";
import { Archived } from "../grid/archived/archived";
import { ArchivedAndGroupWrapper, ContentContainer } from "../grid/grid.styles";
import { Trash } from "../trashed";

import { Wrapper } from "./list.styles";
import { ListTable } from "./list.table";

export const FormList: React.FC<FormSearchProps> = ({ search = "" }) => {
  const { data, isFetching } = useQueryFormsWithStats();
  const isAtLeastLite = config.editions.isAtLeast(Edition.Lite);

  const matchesSearch = createFormSearch(search);
  const filteredForms = data?.filter(matchesSearch);
  const forms = filteredForms?.filter(
    ({ dateArchived }) => dateArchived === null,
  );
  const archivedForms = filteredForms?.filter(
    ({ dateArchived }) => dateArchived !== null,
  );

  useEffect(() => {
    document.title = translate("Forms");
  }, []);

  return (
    <ContentContainer>
      <div id="content" className="content-pane">
        <ActivityAlerts />

        <Wrapper>
          <ListTable
            forms={forms}
            isFetching={isFetching}
            isSearching={search.trim().length > 0}
          />

          {isAtLeastLite && (
            <ArchivedAndGroupWrapper>
              <Archived data={archivedForms} />
            </ArchivedAndGroupWrapper>
          )}
          <Trash />
        </Wrapper>
      </div>
    </ContentContainer>
  );
};
