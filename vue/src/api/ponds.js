import { buildQuery, http } from './http';

export const pondsApi = {
  list(options = {}) {
    return http.get('/ponds', options);
  },

  create(payload, options = {}) {
    return http.post('/ponds', payload, options);
  },

  update(pondId, payload, options = {}) {
    return http.patch(`/ponds/${pondId}`, payload, options);
  },

  remove(pondId, options = {}) {
    return http.delete(`/ponds/${pondId}`, options);
  },

  getLatest(pondId, options = {}) {
    return http.get(`/ponds/${pondId}/latest`, options);
  },

  getReadings(pondId, params = {}, options = {}) {
    return http.get(`/ponds/${pondId}/readings${buildQuery(params)}`, options);
  },

  exportReadingsCsv(pondId, params = {}, options = {}) {
    return http.downloadBlob(`/ponds/${pondId}/readings/export${buildQuery(params)}`, options);
  },

  getHarvestLogs(pondId, options = {}) {
    return http.get(`/ponds/${pondId}/harvest-logs`, options);
  },

  createHarvestLog(pondId, payload, options = {}) {
    return http.post(`/ponds/${pondId}/harvest-logs`, payload, options);
  },

  deleteHarvestLog(pondId, logId, options = {}) {
    return http.delete(`/ponds/${pondId}/harvest-logs/${logId}`, options);
  },
};
