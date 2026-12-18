import AddToProjectModal from "./AddToProjectModal";
import BasicSearch from "./BasicSearch";
import CategorySelect from "./CategorySelect";
import CategoriesListing from "../../processes/categories/components/CategoriesListing.vue";
import ChangeLog from "./ChangeLog";
import ColorSchemeSelector from "./ColorSchemeSelector";
import Column from "./Column";
import ColumnChooser from "./ColumnChooser";
import ColumnConfig from "./ColumnConfig";
import DataFormatSelector from "./DataFormatSelector";
import DataLoadingBasic from "./DataLoadingBasic";
import DataMaskSelector from "./DataMaskSelector";
import DraggableFileUpload from "./DraggableFileUpload";
import EllipsisMenu from "./EllipsisMenu";
import EnterPasswordModal from "../../processes/import/components/EnterPasswordModal.vue";
import FileUploadButton from "./FileUploadButton";
import FormErrorsMixin from "./FormErrorsMixin";
import AssetRedirectMixin from "./AssetRedirectMixin";
import IconSelector from "./IconSelector";
import IconDropdown from "./IconDropdown";
import InputImageCarousel from "./InputImageCarousel.vue";
import Modal from "./Modal";
import ModalSaveVersion from "./ModalSaveVersion.vue";
import PmqlInput from "./PmqlInput";
import PTab from "./PTab";
import PTabs from "./PTabs";
import ProjectSelect from "./ProjectSelect";
import Required from "./Required";
import SelectTemplateModal from "../templates/SelectTemplateModal.vue";
import SelectUserGroup from "./SelectUserGroup";
import SidebarButton from "./SidebarButton";
import {
  buildMcpSetupPrompt, extractRepoName, gitHostOf, gitPlatformOf, stripUrlUserInfo,
} from "../../admin/plugins/mcpSetupPrompt";
import SidebarNav from "./SidebarNav";
import SliderWithInput from "./SliderWithInput";
import DownloadSvgButton from "./DownloadSvgButton.vue";
import CustomExportView from "../../processes/export/components/CustomExportView.vue";
import ExportStateMixin from "../../processes/export/state";
import CreateScreenModal from "../../processes/screens/components/CreateScreenModal.vue";
import CreateScriptModal from "../../processes/scripts/components/CreateScriptModal.vue";
import CreateProcessModal from "../../processes/components/CreateProcessModal.vue";
import EllipsisMenuMixin from "./ellipsisMenuActions";
import ProcessNavigationMixin from "./processNavigation";
import ScreenNavigationMixin from "./screenNavigation";
import ScriptNavigationMixin from "./scriptNavigation";
import DataSourceNavigationMixin from "./dataSourceNavigation";
import DecisionTableNavigationMixin from "./decisionTableNavigation";
import CreateTemplateModal from "../templates/CreateTemplateModal.vue";
import CreatePmBlockModal from "../pm-blocks/CreatePmBlockModal.vue";
import TasksHome from "../../tasks/components/TasksHome.vue";
import RequestsListing from "../../requests/components/RequestsListing.vue";
import FilterTable from "./FilterTable.vue";
import FilterableTable from "../../../jscomposition/system/table/FilterableTable.vue";
import EmptyPlaceholder from "../../../jscomposition/system/placeholders/EmptyPlaceholder.vue";
import LoadingPlaceholder from "../../../jscomposition/system/placeholders/LoadingPlaceholder.vue";
import Pagination from "../../../jscomposition/system/table/Pagination.vue";
import TasksList from '../../tasks/components/TasksList';
import apiDataLoading from '../common/mixins/apiDataLoading';
import datatableMixin from '../common/mixins/datatable';
import DataLoading from '../../components/common/DataLoading';
import AvatarImage from '../../components/AvatarImage';
import FilterTableBodyMixin from "./FilterTableBodyMixin";
import PaginationTable from "./PaginationTable.vue";
import { ellipsisSortClick } from "./UtilsTable";
import TaskTooltip from "../../tasks/components/TaskTooltip.vue";
import Recommendations from "../../components/Recommendations.vue"
import ProgressLoader from "../common/ProgressLoader.vue";
import AddToBundle from "./AddToBundle.vue";
import AiStudioMcpModal from "../../mcp/components/AiStudioMcpModal.vue";
import aiStudioMcpMixin from "../../mcp/aiStudioMcpMixin";
import {
  augmentActionsWithAiStudioMcp,
  AI_STUDIO_MCP_MENU_VALUE,
} from "../../mcp/ellipsisMenuAiStudioMcp";
import { bootstrapAiStudioMcpUi } from "../../mcp/bootstrapAiStudioMcpUi";

export * from "../../../jscomposition/base/table/index";
export * from "../../../jscomposition/system/index";

export {
  AddToProjectModal,
  BasicSearch,
  CategorySelect,
  ChangeLog,
  ColorSchemeSelector,
  Column,
  ColumnChooser,
  ColumnConfig,
  CreateProcessModal,
  CreateScreenModal,
  CreateScriptModal,
  DataFormatSelector,
  DataLoadingBasic,
  DataMaskSelector,
  DataSourceNavigationMixin,
  DecisionTableNavigationMixin,
  DraggableFileUpload,
  EllipsisMenu,
  EnterPasswordModal,
  FileUploadButton,
  FormErrorsMixin,
  AssetRedirectMixin,
  IconSelector,
  IconDropdown,
  InputImageCarousel,
  Modal,
  ModalSaveVersion,
  PmqlInput,
  ProjectSelect,
  PTab,
  PTabs,
  Required,
  SelectTemplateModal,
  SelectUserGroup,
  SidebarButton,
  SidebarNav,
  SliderWithInput,
  DownloadSvgButton,
  CustomExportView,
  ExportStateMixin,
  EllipsisMenuMixin,
  ProcessNavigationMixin,
  CreateTemplateModal,
  CreatePmBlockModal,
  ScreenNavigationMixin,
  ScriptNavigationMixin,
  TasksHome,
  RequestsListing,
  FilterTable,
  FilterableTable,
  EmptyPlaceholder,
  LoadingPlaceholder,
  Pagination,
  TasksList,
  apiDataLoading,
  datatableMixin,
  DataLoading,
  AvatarImage,
  FilterTableBodyMixin,
  PaginationTable,
  ellipsisSortClick,
  TaskTooltip,
  Recommendations,
  ProgressLoader,
  AddToBundle,
  AiStudioMcpModal,
  aiStudioMcpMixin,
  augmentActionsWithAiStudioMcp,
  AI_STUDIO_MCP_MENU_VALUE,
  bootstrapAiStudioMcpUi,
  buildMcpSetupPrompt,
  extractRepoName,
  gitHostOf,
  gitPlatformOf,
  stripUrlUserInfo,
  CategoriesListing,
};
