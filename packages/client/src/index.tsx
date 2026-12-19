import "vite/modulepreload-polyfill";

import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { BreadcrumbProvider } from "@components/breadcrumbs/breadcrumbs.context";
import { ZIndexContextProvider } from "@components/form-controls/context/z-index.context";
import { ThemedSkeleton } from "@components/loaders/skeletons/themed-skeleton";
import { ModalProvider } from "@components/modals/modal.context";
import { queryClient } from "@config/react-query";
import { PortalProvider } from "@editor/builder/contexts/portal.context";
import { store } from "@editor/store";
import { QueryClientProvider } from "@tanstack/react-query";
import { ReactQueryDevtools } from "@tanstack/react-query-devtools";
import { DndProvider } from "react-dnd";
import { HTML5Backend } from "react-dnd-html5-backend";
import { Provider } from "react-redux";
import { BrowserRouter, Route, Routes } from "react-router-dom";

import "../../styles/src/shared/scan-progress.css";
import "../config";
import "./scripts";

import App from "./App";
import { AbTests } from "./app/pages/ab-tests";
import { AiDashboard } from "./app/pages/ai/ai.dashboard";
import { Form, Forms } from "./app/pages/forms";
import { ImportExport } from "./app/pages/import-export";
import { ExportFreeform } from "./app/pages/import-export/export/views/freeform/freeform";
import { ImportExpressForms } from "./app/pages/import-export/import/express-forms/express-forms";
import { ImportFormie } from "./app/pages/import-export/import/formie/v3";
import { ImportFreeformData } from "./app/pages/import-export/import/freeform-data/freeform-data";
import { Integrations } from "./app/pages/integrations";
import { IntegrationsEditor } from "./app/pages/integrations/editor/editor";
import { IntegrationsEmptyView } from "./app/pages/integrations/editor/editor.empty";
import { LimitedUsers } from "./app/pages/limited-users/limited-users";
import { LimitedUsersDetail } from "./app/pages/limited-users/limited-users.detail";
import { SurveyResults } from "./app/pages/surveys/results/results";
import { Welcome } from "./app/pages/welcome/welcome";
import { EscapeStackProvider } from "./contexts/escape/escape.context";
import { SiteProvider } from "./contexts/site/site.context";
import ManualStyles from "./styles/manual";
import { debug } from "./utils/debug";
import { mountFreeformApp } from "./utils/mount-freeform-app";
import { generateUrl } from "./utils/urls";

import "./styles.css";

const showDevtools = import.meta.env.DEV;

debug.log(
  "%c\n" +
    "  ███████╗██████╗ ███████╗███████╗███████╗ ██████╗ ██████╗ ███╗   ███╗\n" +
    "  ██╔════╝██╔══██╗██╔════╝██╔════╝██╔════╝██╔═══██╗██╔══██╗████╗ ████║\n" +
    "  █████╗  ██████╔╝█████╗  █████╗  █████╗  ██║   ██║██████╔╝██╔████╔██║\n" +
    "  ██╔══╝  ██╔══██╗██╔══╝  ██╔══╝  ██╔══╝  ██║   ██║██╔══██╗██║╚██╔╝██║\n" +
    "  ██║     ██║  ██║███████╗███████╗██║     ╚██████╔╝██║  ██║██║ ╚═╝ ██║\n" +
    "  ╚═╝     ╚═╝  ╚═╝╚══════╝╚══════╝╚═╝      ╚═════╝ ╚═╝  ╚═╝╚═╝     ╚═╝\n",
  debug.colors.blue,
);

const renderApp = (): React.ReactElement => (
  <ThemedSkeleton>
    <DndProvider backend={HTML5Backend}>
      <BrowserRouter basename={generateUrl("/", false)}>
        <QueryClientProvider client={queryClient}>
          <SiteProvider>
            <ZIndexContextProvider>
              <EscapeStackProvider>
                <BreadcrumbProvider>
                  <Provider store={store}>
                    <PortalProvider>
                      <ModalProvider>
                        <Breadcrumb id="root" label="Freeform" url="/forms" />
                        <ManualStyles />
                        {showDevtools ? (
                          <ReactQueryDevtools initialIsOpen={false} />
                        ) : null}
                        <Routes>
                          <Route path="/" element={<App />}>
                            <Route path="forms">
                              <Route path=":formId/*" element={<Form />} />
                              <Route index element={<Forms />} />
                            </Route>
                            <Route
                              path="/surveys/:handle"
                              element={<SurveyResults />}
                            />
                            <Route path="welcome" element={<Welcome />} />
                            <Route
                              path="settings/setup"
                              element={<Welcome setup />}
                            />
                            <Route
                              path="integrations"
                              element={<Integrations />}
                            >
                              <Route
                                index
                                element={<IntegrationsEmptyView />}
                              />
                              <Route
                                path=":type/:integration/:id?"
                                element={<IntegrationsEditor />}
                              />
                            </Route>
                            <Route
                              path="settings/ai"
                              element={<AiDashboard />}
                            />
                            <Route path="import" element={<ImportExport />}>
                              <Route
                                path="forms"
                                element={<ImportFreeformData />}
                              />
                              <Route
                                path="express-forms"
                                element={<ImportExpressForms />}
                              />
                              <Route
                                path="formie/v3"
                                element={<ImportFormie />}
                              />
                            </Route>
                            <Route path="export" element={<ImportExport />}>
                              <Route
                                path="forms"
                                element={<ExportFreeform />}
                              />
                            </Route>
                            <Route path="settings/limited-users">
                              <Route
                                path=":id"
                                element={<LimitedUsersDetail />}
                              />
                              <Route index element={<LimitedUsers />} />
                            </Route>
                            <Route path="ab-tests" element={<AbTests />} />
                          </Route>
                        </Routes>
                      </ModalProvider>
                    </PortalProvider>
                  </Provider>
                </BreadcrumbProvider>
              </EscapeStackProvider>
            </ZIndexContextProvider>
          </SiteProvider>
        </QueryClientProvider>
      </BrowserRouter>
    </DndProvider>
  </ThemedSkeleton>
);

window.addEventListener("freeform:mount-client", (event) => {
  const { target, setDisposer } = (
    event as CustomEvent<{
      target: HTMLElement;
      setDisposer: (dispose: () => void) => void;
    }>
  ).detail;
  setDisposer(mountFreeformApp(renderApp, target));
});

if (!document.querySelector("#freeform-client[data-freeform-native]")) {
  mountFreeformApp(renderApp);
}
