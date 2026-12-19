import { h } from 'vue';
import { createVuetify, type IconProps } from 'vuetify';
import {
    VAlert, VApp, VAppBar, VAutocomplete, VAvatar, VBtn, VBtnToggle, VCard, VCardSubtitle,
    VBadge, VSnackbar, VCardText, VCardTitle, VCheckbox, VCombobox, VChip, VCol, VDialog, VDivider,
    VExpansionPanel, VExpansionPanels, VExpansionPanelText, VExpansionPanelTitle,
    VForm, VIcon, VImg, VList, VListItem, VListItemSubtitle, VListItemTitle,
    VListSubheader, VMain, VMenu, VNavigationDrawer, VPagination, VProgressLinear,
    VTooltip, VRow, VSelect, VSheet, VSpacer, VSwitch, VTab, VTabs, VTable, VTextarea, VTextField,
} from 'vuetify/components';
import { themes } from './theme';
import defaults from './defaults';
import 'vuetify/styles';

export const materialize = createVuetify({
    components: {
        VAlert, VApp, VAppBar, VAutocomplete, VAvatar, VBtn, VBtnToggle, VCard, VCardSubtitle,
        VBadge, VSnackbar, VCardText, VCardTitle, VCheckbox, VCombobox, VChip, VCol, VDialog, VDivider,
        VExpansionPanel, VExpansionPanels, VExpansionPanelText, VExpansionPanelTitle,
        VForm, VIcon, VImg, VList, VListItem, VListItemSubtitle, VListItemTitle,
        VListSubheader, VMain, VMenu, VNavigationDrawer, VPagination, VProgressLinear,
        VTooltip, VRow, VSelect, VSheet, VSpacer, VSwitch, VTab, VTabs, VTable, VTextarea, VTextField,
    },
    aliases: { IconBtn: VBtn },
    defaults,
    theme: { defaultTheme: 'light', themes },
    icons: {
        defaultSet: 'remix',
        aliases: {
            info: 'ri-error-warning-line', success: 'ri-checkbox-circle-line',
            warning: 'ri-alert-line', error: 'ri-error-warning-line',
            calendar: 'ri-calendar-2-line', complete: 'ri-check-line', cancel: 'ri-close-line',
            delete: 'ri-close-circle-fill', clear: 'ri-close-line', delimiter: 'ri-circle-line',
            sort: 'ri-arrow-up-line', subgroup: 'ri-arrow-down-s-fill', edit: 'ri-pencil-line',
            ratingEmpty: 'ri-star-line', ratingFull: 'ri-star-fill', ratingHalf: 'ri-star-half-line',
            loading: 'ri-refresh-line', first: 'ri-skip-back-mini-line', last: 'ri-skip-forward-mini-line',
            unfold: 'ri-split-cells-vertical', file: 'ri-attachment-2', plus: 'ri-add-line', minus: 'ri-subtract-line',
            sortAsc: 'ri-arrow-up-line', sortDesc: 'ri-arrow-down-line',
            menu: 'ri-menu-line', close: 'ri-close-line', dropdown: 'ri-arrow-down-s-line',
            expand: 'ri-arrow-down-s-line', collapse: 'ri-arrow-up-s-line',
            next: 'ri-arrow-right-s-line', prev: 'ri-arrow-left-s-line',
            checkboxOn: 'ri-checkbox-line', checkboxOff: 'ri-checkbox-blank-line',
            checkboxIndeterminate: 'ri-checkbox-indeterminate-line',
            radioOn: 'ri-radio-button-line', radioOff: 'ri-checkbox-blank-circle-line',
        },
        sets: { remix: { component: (props: IconProps) => h(props.tag ?? 'i', { class: props.icon, 'aria-hidden': 'true' }) } },
    },
});
