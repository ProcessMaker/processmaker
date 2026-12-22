let sequence = 0;

export function createUniqIdsMixin(prefix = "pm-") {
  return {
    computed: {
      uniqId() {
        if (!this.__pmUniqId) {
          sequence += 1;
          this.__pmUniqId = `${prefix}${sequence}`;
        }

        return this.__pmUniqId;
      },
    },
    methods: {
      uniqueId(value = prefix) {
        sequence += 1;
        return `${value}${sequence}`;
      },
    },
  };
}

export default { createUniqIdsMixin };
