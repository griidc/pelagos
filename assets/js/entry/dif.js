/* eslint-disable import/no-cycle, import/no-extraneous-dependencies,
  import/no-unresolved, import/no-duplicates, import/order,
  import/no-self-import, import/no-relative-packages,
  import/no-named-as-default, import/no-named-as-default-member */
import '../../scss/dif.scss';
import '@fortawesome/fontawesome-free/css/all.min.css';

import TomSelect from 'tom-select';
import 'tom-select/dist/css/tom-select.css';

import JustValidate from 'just-validate';
import JustValidatePluginDate from 'just-validate-plugin-date';

import GeoViz from '../modules/geoViz';
import FullScreenModal from '../modules/fullScreenModal';
import * as turf from '@turf/turf';
import Routing from '../../../vendor/friendsofsymfony/jsrouting-bundle/Resources/public/js/router.min';

import { Modal } from 'flowbite';

import FlashMessage from '../modules/flashMessage';

const DIF_STATES = {
  UNSUBMITTED: '0',
  SUBMITTED: '1',
  APPROVED: '2',
};

document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('difForm');
  const status = document.getElementById('status').value;
  const isDrpm = document.getElementById('isDrpm')?.value === '1';
  const locked = (status !== DIF_STATES.UNSUBMITTED && !isDrpm);

  const geoViz = new GeoViz(document.getElementById('leaflet-map'), {
    loadWizard: !locked,
    showEditControls: !locked,
    showDrawControls: !locked,
    showHomeButton: !locked,
    allowDragging: !locked,
    allowZoom: !locked,
    allowFullScreen: !locked,
  });

  const confirmExtentDialog = new Modal(
    document.getElementById('confirm-extent-modal'),
    {
      backdrop: 'static',
      placement: 'center',
      closable: false,
      backdropClasses: 'z-[9998] bg-gray-900/70 fixed inset-0',
    },
    {
      id: 'confirm-extent-modal',
      override: true,
    },
  );

  const flashMessage = new FlashMessage(
    document.getElementById('flash-container'),
    'Please complete all required fields.',
    'error',
  );

  const formValidate = new JustValidate(form, {
    errorLabelStyle: {
      color: '#b81111',
      fontWeight: 'bold',
    },
  });

  const spatialExtentRadios = document.getElementsByName('has-extent');
  const spatialExtentGeometry = document.getElementById('spatial-extent-geometry');
  const spatialExtentDescription = document.getElementById('spatial-extent-description');
  spatialExtentRadios.forEach((radio) => {
    const spatialExtentGeometryField = document.getElementById('spatialExtentGeometry');
    const spatialExtentDescriptionField = document.getElementById('spatialExtentDescription');

    if (spatialExtentDescriptionField.value && radio.value === 'no-extent') {
      spatialExtentGeometry.classList.add('hidden');
      spatialExtentDescription.classList.remove('hidden');
      spatialExtentGeometryField.value = '';
      geoViz.clearMap();
      const spatialRadio = radio;
      spatialRadio.checked = true;
    }

    if (spatialExtentGeometryField.value && radio.value === 'yes-extent') {
      spatialExtentGeometry.classList.remove('hidden');
      spatialExtentDescription.classList.add('hidden');
      const spatialRadio = radio;
      spatialRadio.checked = true;
      geoViz.fixMapSize();
      const url = Routing.generate('pelagos_app_gml_to_geojson');
      fetch(url, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
        },
        body: JSON.stringify({
          gml: spatialExtentGeometryField.value,
        }),
      })
        .then((response) => response.json())
        .then((json) => {
          const geoJSON = JSON.parse(json.geojson);
          const geometry = geoJSON ? geoJSON.geometry : null;
          if (geometry) {
            geoViz.addFeature(geoJSON);
          }
        });
    }

    radio.addEventListener('change', (e) => {
      if (spatialExtentDescriptionField.value || spatialExtentGeometryField.value) {
        e.preventDefault();
        confirmExtentDialog.show();

        const confirmExtentModalPromise = new Promise((resolve) => {
          document.querySelector('[data-confirm-yes="confirm-extent-modal"]').addEventListener('click', () => {
            confirmExtentDialog.hide();
            resolve(true);
          });
          document.querySelector('[data-confirm-no="confirm-extent-modal"]').addEventListener('click', () => {
            confirmExtentDialog.hide();
            resolve(false);
          });
        });

        confirmExtentModalPromise.then((confirmed) => {
          if (!confirmed) {
            // canceling, so set back to previous selection.
            if (e.target.value === 'yes-extent') {
              document.getElementById('no-extent').checked = true;
            } else if (e.target.value === 'no-extent') {
              document.getElementById('yes-extent').checked = true;
            }
          } else if (confirmed) {
            if (e.target.value === 'yes-extent') {
              spatialExtentGeometry.classList.remove('hidden');
              spatialExtentDescription.classList.add('hidden');
              spatialExtentDescriptionField.value = '';
              geoViz.fixMapSize();
            } else if (e.target.value === 'no-extent') {
              spatialExtentGeometry.classList.add('hidden');
              spatialExtentDescription.classList.remove('hidden');
              spatialExtentGeometryField.value = '';
              geoViz.clearMap();
            }

            formValidate.revalidateField('#has-extent');
          }
        });

        return;
      }

      if (e.target.value === 'yes-extent') {
        spatialExtentGeometry.classList.remove('hidden');
        spatialExtentDescription.classList.add('hidden');
        spatialExtentDescriptionField.value = '';
        geoViz.fixMapSize();
      } else if (e.target.value === 'no-extent') {
        spatialExtentGeometry.classList.add('hidden');
        spatialExtentDescription.classList.remove('hidden');
        spatialExtentGeometryField.value = '';
        geoViz.clearMap();
      }
    });
  });

  const funders = document.getElementById('funders');
  const fundersSelect = new TomSelect(funders, {
    maxOptions: null,
    closeAfterSelect: true,
    hidePlaceholder: true,
    plugins: ['remove_button', 'clear_button'],
  });

  const researchGroup = document.getElementById('researchGroup');
  const researchGroupSelect = new TomSelect(researchGroup, {
    maxOptions: null,
    closeAfterSelect: true,
    hidePlaceholder: true,
    plugins: [
      'dropdown_input',
    ],
    render: {
      option(data, escape) {
        return `<div locked="${escape(data.locked)}">${escape(data.text)}</div>`;
      },
    },
  });

  formValidate
    .addField('#researchGroup', [
      {
        rule: 'required',
        errorMessage: 'Project title is required.',
      },
    ])
    .addField('#primaryPointOfContact', [
      {
        rule: 'required',
        errorMessage: 'Primary point of contact is required.',
      },
    ])
    .addField('#funders', [
      {
        rule: 'required',
        errorMessage: 'Funder is required.',
      },
    ])
    .addField('#title', [
      {
        rule: 'required',
        errorMessage: 'Title is required.',
      },
    ])
    .addField('#abstract', [
      {
        rule: 'required',
        errorMessage: 'Abstract is required.',
      },
    ])
    .addRequiredGroup('#dataSize', 'Dataset size is required.', {
      errorsContainer: '#datasize-error',
    })
    .addField('#estimatedStartDate', [
      {
        plugin: JustValidatePluginDate(() => ({
          format: 'yyyy-MM-dd',
          required: true,
        })),
        errorMessage: 'Date is required.',
      },
      {
        plugin: JustValidatePluginDate((fields) => ({
          required: true,
          format: 'yyyy-MM-dd',
          isBeforeOrEqual: fields['#estimatedEndDate'].elem.value,
        })),
        errorMessage: 'Date cannot be after end date.',
      },
    ])
    .addField('#estimatedEndDate', [
      {
        plugin: JustValidatePluginDate(() => ({
          format: 'yyyy-MM-dd',
          required: true,
        })),
        errorMessage: 'Date is required.',
      },
      {
        plugin: JustValidatePluginDate((fields) => ({
          required: true,
          format: 'yyyy-MM-dd',
          isAfterOrEqual: fields['#estimatedStartDate'].elem.value,
        })),
        errorMessage: 'Date cannot be before start date.',
      },
    ])
    .onValidate(({ isValid, isSubmitted }) => {
      const sections = document.querySelectorAll('section[data-form-section]');
      Array.from(sections).forEach((section) => {
        let valid = true;
        const errorFields = section.querySelectorAll('.just-validate-error-field');
        if (errorFields.length > 0) {
          valid = false;
        }
        const buttonErrorContainer = document.querySelector(section.dataset.buttonErrorContainer);
        buttonErrorContainer?.classList.remove('hidden', 'fa-xmark', 'fa-check', 'error-label', 'success-label');
        if (isSubmitted) {
          if (valid) {
            buttonErrorContainer?.classList.add('fa-check', 'success-label');
          } else {
            buttonErrorContainer?.classList.add('fa-xmark', 'error-label');
          }
        }

        if (!isValid && isSubmitted) {
          flashMessage.show();
        }
      });
    })
    .onSuccess((event) => {
      const successEvent = event;
      successEvent.currentTarget.submitAction.value = event.submitter.name;
      successEvent.currentTarget.submit();
    });

  const estimatedStartDate = document.getElementById('estimatedStartDate');
  estimatedStartDate.addEventListener('changeDate', () => {
    if (formValidate.isSubmitted) {
      formValidate.revalidateField('#estimatedStartDate');
      formValidate.revalidateField('#estimatedEndDate');
    }
  });

  const estimatedEndDate = document.getElementById('estimatedEndDate');
  estimatedEndDate.addEventListener('changeDate', () => {
    if (formValidate.isSubmitted) {
      formValidate.revalidateField('#estimatedStartDate');
      formValidate.revalidateField('#estimatedEndDate');
    }
  });

  const revalidateDatesOnBlur = () => {
    if (estimatedStartDate.value.trim() && estimatedEndDate.value.trim()) {
      formValidate.revalidateField('#estimatedStartDate');
      formValidate.revalidateField('#estimatedEndDate');
    }
  };
  estimatedStartDate.addEventListener('blur', revalidateDatesOnBlur);
  estimatedEndDate.addEventListener('blur', revalidateDatesOnBlur);

  function populateResearchGroupContacts(contacts) {
    const pointOfContactDropdowns = document.querySelectorAll('.point-of-contact');
    pointOfContactDropdowns.forEach((element) => {
      const dropdown = element;
      const selectedValue = dropdown.getAttribute('data-value');
      dropdown.innerHTML = '';
      const defaultOption = document.createElement('option');
      defaultOption.value = '';
      if (contacts.length === 0) {
        defaultOption.textContent = 'Please select a project first.';
        defaultOption.disabled = true;
        dropdown.disabled = true;
      } else {
        dropdown.disabled = false;
      }
      defaultOption.selected = true;
      dropdown.appendChild(defaultOption);
      contacts.forEach((item) => {
        const option = document.createElement('option');
        option.value = item.id;
        option.textContent = `${item.name} (${item.email})`;
        if (item.id === parseInt(selectedValue, 10)) {
          option.selected = true;
        }
        dropdown.appendChild(option);
      });
      if (status !== DIF_STATES.UNSUBMITTED && !isDrpm) {
        dropdown.disabled = true;
      }
    });
  }

  function loadResearchGroupDowndowns(researchGroupId) {
    if (!researchGroupId) {
      populateResearchGroupContacts([]);
      return;
    }
    const url = Routing.generate('pelagos_dif_get_research_group_contacts', { id: researchGroupId });
    let contacts = [];
    fetch(url)
      .then((response) => response.json())
      .then((json) => {
        contacts = json.Contacts;
      })
      .finally(() => {
        populateResearchGroupContacts(contacts);
      });
  }

  researchGroupSelect.on('change', (value) => {
    loadResearchGroupDowndowns(value);
  });

  if (researchGroupSelect.getValue() && researchGroupSelect.getValue() !== '') {
    researchGroupSelect.lock();
    loadResearchGroupDowndowns(researchGroupSelect.getValue());
  }

  if (isDrpm) {
    researchGroupSelect.unlock();
  }

  if (locked) {
    const formFields = form.querySelectorAll('input, select, textarea, button:not(.button-navigation)');
    formFields.forEach((field) => {
      const formField = field;
      researchGroupSelect.disable();
      fundersSelect.disable();
      formField.disabled = true;
    });

    const lockedMessage = new FlashMessage(
      document.getElementById('flash-container'),
      'This DIF has been locked for editing. Please contact '
      + '<a class="pagelink" href="mailto:help@griidc.org">help@griidc.org</a> if revisions are required.',
      'warning',
    );
    lockedMessage.show();
  }

  document.addEventListener('sectionChange', (event) => {
    if (event.detail && event.detail.section === 'extent') {
      geoViz.redrawMap();
    }
  });

  const saveButon = document.querySelectorAll('[saveAndContinue]');
  Array.from(saveButon).forEach((btn) => btn.addEventListener('click', () => {
    // formValidate.destroy();
    form.submitAction.value = 'saveAndContinue';
    form.dispatchEvent(new Event('submit', { bubbles: true }));
  }));

  const mainSection = document.getElementById('mainsection');
  mainSection?.classList.remove('loading');

  geoViz.on('geojsonupdated', (e) => {
    const geometryType = e.geojson ? turf.getType(e.geojson) : '';
    let geometry = null;
    if (geometryType === 'Point') {
      const geoJSON = geoViz.getDrawnFeaturesAsGeoJSON();
      const combinedFeature = turf.combine(geoJSON);
      geometry = combinedFeature.features.length > 0 ? combinedFeature.features[0].geometry : null;

      if (!geometry) {
        document.getElementById('spatialExtentGeometry').value = '';
        return;
      }
    } else {
      geometry = e.geojson ? e.geojson.geometry : '';
      if (!geometry || e.removed === true) {
        document.getElementById('spatialExtentGeometry').value = '';
        return;
      }
    }

    const url = Routing.generate('pelagos_app_geojson_to_gml');
    fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({
        geometry,
      }),
    })
      .then((response) => response.json())
      .then((json) => {
        const gmlOutput = json.gml;
        console.warn('GML Output:', gmlOutput);
        document.getElementById('spatialExtentGeometry').value = gmlOutput;
      });
  });

  const dashboardUrl = Routing.generate('app_ui_dashboard');

  const fullScreenModal = new FullScreenModal({
    title: 'Welcome to the new Dataset Information Form (DIF)!',
    cookieName: 'new-dif-acknowledged',
    content: `
    New Features Include:
      <ul style="list-style: disc; margin: 1rem 0; padding-left: 1.5rem;">
        <li>Cleaner look and feel</li>
        <li>Tabs on the side to navigate sections</li>
        <li>New spatial extent map</li>
      </ul>
      <p>
        Important Notes:
      </p>
      <p>
        A listing of datasets that you have created are now located on the
        <a href="${dashboardUrl}" class="pagelink" target="_blank">User Dashboard</a>.
        If you would like to work on a previously saved DIF, please use the
        <a href="${dashboardUrl}" class="pagelink" target="_blank">Dashboard</a> to load
        the DIF.
      </p>
    `,
  });

  window.addEventListener('load', () => {
    fullScreenModal.show();
  });
});
