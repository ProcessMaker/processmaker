import Vue from "vue";
import CaseDetail from "./components/CaseDetail.vue";
import Tabs from "./components/Tabs.vue";
import Timeline from "../../../js/components/Timeline.vue";
import StageBar from "./components/StageBar.vue";
import { CollapsableContainer } from "../../base";
import { cases } from "./store";
import {
  updateUserConfiguration, getUserConfiguration, getCommentsData, updateRequest, retryRequest, rollbackTask,
} from "./api";
import {
  useStore, getRequest, getRequestId, getStageName, getProgressStage,
} from "./variables";

Vue.globalStore.registerModule("core:cases", cases);

window.addEventListener("load", () => {
  const caseDetail = new Vue({
    el: "#case-detail",
    components: {
      CaseDetail, Tabs, CollapsableContainer, Timeline, StageBar,
    },
    data() {
      const t = window.temporal;
      return {
        data: t.data,
        request: t.request,
        canCancel: t.canCancel,
        canViewPrint: t.canViewPrint,
        errorTaskId: t.errorTaskId,
        rollbackToName: t.rollbackToName,
        status: "ACTIVE",
        userRequested: [],
        errorLogs: t.errorLogs,
        packages: [],
        processId: t.processId,
        canViewComments: t.canViewComments,
        disabled: false,
        retryDisabled: false,
        tabDefault: "details",
        collapseContainer: true,
        tabs: [
          {
            name: "Details",
            href: "#details",
            current: "details",
            show: true,
            content: null,
          },
          {
            name: "Comments",
            href: "#comments",
            current: "comments",
            show: true,
            content: null,
          },
        ],
        headerModel: false,
        progressStage: getProgressStage(),
        stageName: getStageName(),
      };
    },
    computed: {
      /**
       * Get the list of participants in the request.
       *
       */
      participants() {
        return this.request.participants;
      },
      classStatusCard() {
        const header = {
          ACTIVE: "active-style",
          COMPLETED: "active-style",
          CANCELED: "canceled-style ",
          ERROR: "canceled-style",
        };
        return `tw-rounded-md text-status ${header[this.request.status.toUpperCase()]}`;
      },
      labelDate() {
        const label = {
          ACTIVE: "In Progress Since",
          COMPLETED: "Completed On",
          CANCELED: "Canceled ",
          ERROR: "Failed On",
        };
        return label[this.request.status.toUpperCase()];
      },
      statusDate() {
        const status = {
          ACTIVE: this.request.created_at,
          COMPLETED: this.request.completed_at,
          CANCELED: this.request.updated_at,
          ERROR: this.request.updated_at,
        };

        return status[this.request.status.toUpperCase()];
      },
      statusLabel() {
        const status = {
          ACTIVE: this.$t("In Progress"),
          COMPLETED: this.$t("Completed"),
          CANCELED: this.$t("Canceled"),
          ERROR: this.$t("Error"),
        };

        return status[this.request.status.toUpperCase()];
      },
      requestBy() {
        return [this.request.user];
      },
      panCommentInVueOptionsComponents() {
        return "pan-comment" in Vue.options.components;
      },

    },
    async mounted() {
      const store = useStore();
      this.packages = window.ProcessMaker.requestShowPackages;

      const response = await this.getUserConf();

      store.commit("core:cases/updateUserConfiguration", response);
      this.collapseContainer = store.getters["core:cases/getCollapseContainer"];
    },
    methods: {
      onCancel() {
        ProcessMaker.confirmModal(
          this.$t("Caution!"),
          this.$t("Are you sure you want cancel this request?"),
          "",
          () => {
            this.okCancel();
          },
        );
      },
      async onToogleContainer(value) {
        const store = useStore();
        store.commit("core:cases/updateCollapseContainer", value);

        const userConf = store.getters["core:cases/getUserConfiguration"];

        const response = await updateUserConfiguration({
          user_id: userConf.user_id,
          ui_configuration: userConf.ui_configuration,
        });
      },
      getUserConf: async () => {
        const response = await getUserConfiguration();

        return {
          user_id: response.user_id,
          ui_configuration: JSON.parse(response.ui_configuration),
        };
      },
      getCommentsData: async () => {
        const request = getRequest();

        const response = await getCommentsData({
          params: {
            type: "COMMENT,REPLY",
            order_direction: "desc",
            case_number: request.case_number,
          },
        });

        return response;
      },
      async okCancel() {
        // single click
        if (this.disabled) {
          return;
        }
        this.disabled = true;
        try {
          await updateRequest(getRequestId(), {
            status: "CANCELED",
          });

          ProcessMaker.alert(this.$t("The request was canceled."), "success");
          window.location.reload();
        } catch (error) {
          this.disabled = false;
        }
      },
      onComplete() {
        ProcessMaker.confirmModal(
          this.$t("Caution!"),
          this.$t("Are you sure you want to complete this request?"),
          "",
          async () => {
            await updateRequest(getRequestId(), {
              status: "COMPLETED",
            });
            ProcessMaker.alert(this.$t("Request Completed"), "success");
            window.location.reload();
          },
        );
      },
      onRetry() {
        const apiRequest = async () => {
          this.retryDisabled = true;
          let success = false;

          try {
            const response = await retryRequest(getRequestId());
            const { message } = response.data;
            success = response.data.success || false;

            if (success) {
              if (Array.isArray(message)) {
                message.forEach((line) => ProcessMaker.alert(this.$t(line), "success"));
              }
            } else {
              ProcessMaker.alert(this.$t("Request could not be retried"), "danger");
            }
          } finally {
            setTimeout(() => window.location.reload(), success ? 3000 : 1000);
          }
        };

        ProcessMaker.confirmModal(
          this.$t("Confirm"),
          this.$t("Are you sure you want to retry this request?"),
          "default",
          apiRequest,
        );
      },
      onRollback() {
        ProcessMaker.confirmModal(
          this.$t("Confirm"),
          this.$t(
            "Are you sure you want to rollback to the task {{name}}? "
            + "Warning! This request will continue as the current published process version.",
            { name: this.rollbackToName },
          ),
          "default",
          async () => {
            await rollbackTask(this.errorTaskId);
            window.location.reload();
          },
        );
      },
    },
  });
});
