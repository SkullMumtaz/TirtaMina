import { buildQuery, http } from './http';

export const alertsApi = {
  list(params = {}, options = {}) {
    return http.get(`/alerts${buildQuery(params)}`, options);
  },

  markRead(alertId, options = {}) {
    return http.patch(`/alerts/${alertId}/read`, undefined, options);
  },

  markAllRead(pondId = null, options = {}) {
    return http.post('/alerts/read-all', pondId ? { pond_id: pondId } : {}, options);
  },

  remove(alertId, options = {}) {
    return http.delete(`/alerts/${alertId}`, options);
  },

  clearOld(params = {}, options = {}) {
    return http.delete(`/alerts${buildQuery(params)}`, options);
  },
};
