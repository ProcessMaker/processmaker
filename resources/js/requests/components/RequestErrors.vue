<template>
    <div class="data-table">
        <div>
            <pm-vue-table :api-mode="false"
                      :no-data-template="$t('No Data Available')"
                      :fields='fields'
                      :data="errors"
                      data-path="data">
                <template v-slot:message="props">
                    <h6>{{props.rowData.message}}</h6>
                    <pre class="error-body">{{props.rowData.body}}</pre>
                </template>
                <template v-slot:datetime="props">
                    {{formatDate(props.rowData.created_at)}}
                </template>
                <template v-slot:element="props">
                    <div class='error-element'>{{props.rowData.element_name}}</div>
                    <span class="badge badge-secondary">{{props.rowData.element_id}}</span>
                </template>
            </pm-vue-table>
        </div>
    </div>
</template>

<script>
    import datatableMixin from "../../components/common/mixins/datatable";
    import moment from "moment";
    export default {
        mixins: [datatableMixin],
        props: ["errors"],
        data() {
            return {
                additionalParams: "",
                fields: [
                    {
                      title: () => this.$t("Error"),
                        name: "__slot:message",
                        sortField: "message",
                    },
                    {
                      title: () => this.$t("Time"),
                        name: "__slot:datetime",
                        sortField: "created_at",
                    },
                    {
                      title: () => this.$t("Element"),
                        name: "__slot:element",
                        sortField: "element_name",
                    },
                ],
            };
        },
        methods: {
            formatDate(date) {
                return moment(date).fromNow();
            },
            fetch() {
            }
        }
    };
</script>

<style lang="scss" scoped>
    .error-body {
      word-break: break-word;
      overflow-x: auto;
      font-size: 87.5%;
      max-width: 992px; // Not a fan of hard-coding this value, but it's equivalent to $screen-md-max
    }

    .error-element {
      white-space: pre;
    }
</style>
